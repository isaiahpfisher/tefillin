<?php

namespace App\Http\Controllers;

use App\Http\Requests\Library\StoreDocumentRequest;
use App\Http\Requests\Library\UpdateDocumentRequest;
use App\Library\CreateDocument;
use App\Library\LibraryItems;
use App\Library\LibraryTree;
use App\Library\StarterText;
use App\Library\TextSplitter;
use App\Library\UpdateDocument;
use App\Models\Attempt;
use App\Models\Document;
use App\Models\Section;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Texts the user memorizes: catechisms, creeds, prayers, or anything else
 * (§4.5). Each has sections of cards, the way a book has chapters of verses.
 */
class DocumentController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('documents/create');
    }

    /**
     * Propose cards from pasted text, for the user to adjust before saving.
     */
    public function split(Request $request, TextSplitter $splitter): JsonResponse
    {
        $validated = $request->validate(
            ['text' => ['required', 'string', 'max:200000']],
            [
                'text.required' => 'Paste some text or choose a file.',
                'text.max' => 'That’s too long. Add up to 200,000 characters at a time.',
            ],
        );

        return response()->json($splitter->split($validated['text']));
    }

    public function store(StoreDocumentRequest $request, CreateDocument $create): RedirectResponse
    {
        $document = $create($this->user($request), $request->string('title')->toString(), $request->sections());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Added to your library.']);

        return to_route('documents.show', $document);
    }

    /**
     * Add a creed or catechism as the user's own text. If they already have
     * it, it's opened instead.
     */
    public function storeStarter(Request $request, CreateDocument $create): RedirectResponse
    {
        $validated = $request->validate(['starter' => ['required', Rule::enum(StarterText::class)]]);
        $starter = StarterText::from($validated['starter']);
        $user = $this->user($request);

        $document = $user->documents()->where('title', $starter->title())->first();

        if ($document === null) {
            $document = $create($user, $starter->title(), $starter->sections());
            Inertia::flash('toast', ['type' => 'success', 'message' => "Added {$starter->title()}."]);
        }

        return to_route('documents.show', $document);
    }

    public function show(Request $request, Document $document, LibraryTree $tree): Response|JsonResponse
    {
        $user = $this->user($request);
        $this->assertOwn($user, $document);

        $today = $user->today();
        $sections = $document->sections()
            ->with(['units' => fn ($query) => $query->active()->with('reviewState')])
            ->get()
            ->filter(fn (Section $section) => $section->units->isNotEmpty())
            ->values();
        $units = $sections->flatMap(fn (Section $section) => $section->units);
        $latest = Attempt::where('attemptable_type', 'unit')
            ->whereIn('attemptable_id', $units->pluck('id'))
            ->latest('id')
            ->get()
            ->unique('attemptable_id')
            ->keyBy('attemptable_id');

        // Numbered through the whole text, as a catechism's questions are.
        $numbers = $sections->flatMap(fn (Section $section) => $section->units->pluck('id'))->values()->flip();

        return $this->page($request, 'documents/show', [
            'id' => $document->id,
            'is_esv' => $document->isEsv(),
            'title' => $document->title,
            'threshold' => $user->threshold,
            'progress' => $tree->progress($units->all(), $today),
            'sections' => $sections->map(fn (Section $section) => [
                'id' => $section->id,
                'title' => $section->title,
                'progress' => $tree->progress($section->units->all(), $today),
                'units' => $section->units->values()->map(fn (Unit $unit) => [
                    'id' => $unit->id,
                    'number' => $numbers[$unit->id] + 1,
                    'prompt' => $unit->prompt,
                    'text' => (string) $unit->recitation_text,
                    'status' => match (true) {
                        $unit->reviewState === null => 'new',
                        $unit->reviewState->isMature() => 'memorized',
                        default => 'learning',
                    },
                    'due_on' => $unit->reviewState?->due_on,
                    'is_due' => $unit->reviewState !== null && $unit->reviewState->due_on <= $today->date,
                    'last_score' => isset($latest[$unit->id]) ? (int) round($latest[$unit->id]->accuracy) : null,
                ])->values(),
            ]),
        ]);
    }

    public function edit(Request $request, Document $document): Response
    {
        $this->assertOwn($this->user($request), $document);

        $sections = $document->sections()
            ->with(['units' => fn ($query) => $query->active()->with('reviewState')])
            ->get()
            ->filter(fn (Section $section) => $section->units->isNotEmpty());

        return Inertia::render('documents/edit', [
            'id' => $document->id,
            'title' => $document->title,
            'sections' => $sections->values()->map(fn (Section $section) => [
                'id' => $section->id,
                'title' => $section->title,
                'units' => $section->units->values()->map(fn (Unit $unit, int $index) => [
                    'id' => $unit->id,
                    'number' => $index + 1,
                    'prompt' => $unit->prompt,
                    'recitation_text' => $unit->recitation_text,
                    'scheduled' => $unit->reviewState !== null,
                ]),
            ]),
        ]);
    }

    public function update(UpdateDocumentRequest $request, Document $document, UpdateDocument $update): RedirectResponse
    {
        $this->assertOwn($this->user($request), $document);

        $update($document, $request->string('title')->toString(), $request->sections());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Your changes are saved.']);

        return to_route('documents.show', $document);
    }

    public function destroy(Request $request, Document $document, LibraryItems $items): RedirectResponse
    {
        $this->assertOwn($this->user($request), $document);

        $items->deleteDocument($document);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$document->title} is out of your library."]);

        return to_route('library.index');
    }

    private function assertOwn(User $user, Document $document): void
    {
        abort_unless($document->user_id === $user->id, 404);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}

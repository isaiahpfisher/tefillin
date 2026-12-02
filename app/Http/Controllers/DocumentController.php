<?php

namespace App\Http\Controllers;

use App\Http\Requests\Library\StoreDocumentRequest;
use App\Http\Requests\Library\UpdateDocumentRequest;
use App\Library\CreateDocument;
use App\Library\TextSplitter;
use App\Library\UnitText;
use App\Library\UpdateDocument;
use App\Models\Document;
use App\Models\Passage;
use App\Models\ReviewState;
use App\Models\Section;
use App\Models\Unit;
use App\Models\User;
use App\Support\PracticeDay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DocumentController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('documents/create');
    }

    /**
     * Propose a split for the user to review. Nothing is saved yet.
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
        /** @var User $user */
        $user = $request->user();

        $document = $create($user, $request->string('title')->toString(), $request->sections());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Added to your library.']);

        return to_route('documents.show', $document);
    }

    public function show(Request $request, Document $document, UnitText $text): Response
    {
        /** @var User $user */
        $user = $request->user();

        $this->assertVisible($user, $document);

        $today = $user->today();
        $sections = $document->sections()
            ->with(['units' => fn ($query) => $query->active()->with('reviewState')])
            ->get();
        $passages = Passage::active()
            ->whereIn('section_id', $sections->pluck('id'))
            ->with('reviewState')
            ->get()
            ->keyBy('section_id');
        $units = $sections->flatMap(fn (Section $section) => $section->units);
        $texts = $text->forUnits($units);

        return Inertia::render('documents/show', [
            'id' => $document->id,
            'is_esv' => $document->isEsv(),
            'title' => $document->title,
            'built_in' => $document->built_in_text !== null,
            'has_more' => $units->count() < count($document->built_in_text?->items() ?? []),
            'sections' => $sections->filter(fn (Section $section) => $section->units->isNotEmpty())->values()->map(function (Section $section) use ($passages, $texts, $today) {
                /** @var Passage|null $passage */
                $passage = $passages->get($section->id);

                return [
                    'id' => $section->id,
                    'title' => $section->title,
                    'passage' => $passage === null ? null : ['id' => $passage->id, ...$this->schedule($passage->reviewState, $today)],
                    'units' => $section->units->map(fn (Unit $unit) => [
                        'id' => $unit->id,
                        'question_number' => $unit->built_in_text?->hasQuestions() ? $unit->item_number : null,
                        'prompt' => $unit->prompt,
                        'text' => $texts[$unit->id],
                        ...$this->schedule($unit->reviewState, $today),
                    ]),
                ];
            }),
        ]);
    }

    public function edit(Request $request, Document $document): Response
    {
        /** @var User $user */
        $user = $request->user();

        $this->assertEditable($user, $document);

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
                'units' => $section->units->map(fn (Unit $unit) => [
                    'id' => $unit->id,
                    'prompt' => $unit->prompt,
                    'recitation_text' => $unit->recitation_text,
                    'scheduled' => $unit->reviewState !== null,
                ]),
            ]),
        ]);
    }

    public function update(UpdateDocumentRequest $request, Document $document, UpdateDocument $update): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->assertEditable($user, $document);

        $update($document, $request->string('title')->toString(), $request->sections());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Your changes are saved.']);

        return to_route('documents.show', $document);
    }

    private function assertVisible(User $user, Document $document): void
    {
        abort_unless($document->user_id === $user->id && $document->archived_at === null, 404);
    }

    /**
     * A built-in text is the same for everyone, so it can't be edited.
     */
    private function assertEditable(User $user, Document $document): void
    {
        $this->assertVisible($user, $document);

        abort_if($document->built_in_text !== null, 404);
    }

    /**
     * @return array{due_on: string|null, is_due: bool}
     */
    private function schedule(?ReviewState $state, PracticeDay $today): array
    {
        return [
            'due_on' => $state?->due_on,
            'is_due' => $state !== null && $state->due_on <= $today->date,
        ];
    }
}

<?php

namespace App\Http\Controllers;

use App\Bible\Book;
use App\Bible\InvalidReference;
use App\Bible\VerseRange;
use App\Http\Requests\Library\AddScriptureRequest;
use App\Http\Requests\Library\AddVerseRangesRequest;
use App\Library\AddedScripture;
use App\Library\AddScripture;
use App\Library\EsvLimitExceeded;
use App\Library\LibraryItems;
use App\Library\LibraryTree;
use App\Library\MissingUnitText;
use App\Library\UnitText;
use App\Models\Collection;
use App\Models\Document;
use App\Models\Passage;
use App\Models\ReviewState;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use App\Services\Esv\EsvRequestFailed;
use App\Support\PracticeDay;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LibraryController extends Controller
{
    public function index(Request $request, LibraryTree $tree, LibraryItems $items): Response
    {
        return Inertia::render('library/index', [
            'translations' => Translation::available()->orderBy('code')->get(['id', 'code', 'name']),
            'default_translation_id' => $this->user($request)->defaultTranslation()?->id,
            'tree' => $tree->for($this->user($request)),
            'collections' => $this->user($request)->collections()
                ->withCount([
                    'units' => fn ($query) => $query->active(),
                    'passages' => fn ($query) => $query->active(),
                    'documents' => fn ($query) => $query->active(),
                ])
                ->orderBy('name')
                ->get()
                ->map(fn (Collection $collection) => [
                    'id' => $collection->id,
                    'name' => $collection->name,
                    'strictness' => $collection->strictness->value,
                    'threshold' => $collection->threshold,
                    'items' => (int) $collection->getAttribute('units_count')
                        + (int) $collection->getAttribute('passages_count')
                        + (int) $collection->getAttribute('documents_count'),
                ]),
            'archived' => $items->archivedRows($this->user($request)),
            'documents' => $this->user($request)->documents()
                ->active()
                ->withCount(['units as items' => fn ($query) => $query->whereNull('units.archived_at')])
                ->orderBy('title')
                ->get()
                ->map(fn (Document $document) => [
                    'id' => $document->id,
                    'title' => $document->title,
                    'built_in' => $document->built_in_text !== null,
                    'items' => $document->getAttribute('items'),
                ]),
        ]);
    }

    public function store(AddScriptureRequest $request, AddScripture $add): RedirectResponse
    {
        $translation = Translation::findOrFail($request->integer('translation_id'));

        try {
            $added = $add($this->user($request), $translation, $request->string('references')->toString());
        } catch (InvalidReference|EsvLimitExceeded $e) {
            throw ValidationException::withMessages(['references' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $this->summary($added)]);

        return back();
    }

    /**
     * Pick chapters or verses instead of typing references (§4.4).
     */
    public function browse(Request $request): Response
    {
        return Inertia::render('library/browse', [
            'translations' => Translation::available()->orderBy('code')->get(['id', 'code', 'name']),
            'default_translation_id' => $this->user($request)->defaultTranslation()?->id,
            'books' => array_map(fn (Book $book) => [
                'number' => $book->value,
                'label' => $book->label(),
                'chapter_label' => $book->chapterLabel(),
                'verses' => array_map($book->verseCount(...), range(1, $book->chapterCount())),
            ], Book::cases()),
        ]);
    }

    public function addRanges(AddVerseRangesRequest $request, AddScripture $add): RedirectResponse
    {
        $translation = Translation::findOrFail($request->integer('translation_id'));

        try {
            $added = $add->ranges($this->user($request), $translation, $request->verseRanges());
        } catch (EsvLimitExceeded $e) {
            throw ValidationException::withMessages(['ranges' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $this->summary($added)]);

        return to_route('library.index');
    }

    public function chapter(Request $request, Translation $translation, int $bookNumber, int $chapter, UnitText $text): Response
    {
        $book = Book::tryFrom($bookNumber);

        abort_unless($book?->hasChapter($chapter), 404);

        $user = $this->user($request);
        $scope = [
            'user_id' => $user->id,
            'translation_id' => $translation->id,
            'book' => $book->value,
            'chapter' => $chapter,
        ];

        $units = Unit::active()->where($scope)->with(['reviewState', 'translation'])->withCount('passages')->orderBy('verse')->get();

        abort_if($units->isEmpty(), 404);

        $passages = Passage::active()->where($scope)->with('reviewState')->orderBy('start_verse')->orderBy('end_verse')->get();
        $today = $user->today();

        try {
            $texts = $text->forUnits($units);
        } catch (EsvRequestFailed|MissingUnitText) {
            $texts = null;
        }

        return Inertia::render('library/chapter', [
            'translation' => [
                'code' => $translation->code,
                'name' => $translation->name,
                'is_esv' => $translation->isEsv(),
            ],
            'label' => VerseRange::wholeChapter($book, $chapter)->label(),
            'text_available' => $texts !== null,
            'passages' => $passages->map(fn (Passage $passage) => [
                'id' => $passage->id,
                'label' => $passage->label(),
                'verses' => (int) $passage->end_verse - (int) $passage->start_verse + 1,
                ...$this->schedule($passage->reviewState, $today),
            ]),
            'verses' => $units->map(fn (Unit $unit) => [
                'id' => $unit->id,
                'verse' => $unit->verse,
                'in_passage' => $unit->passages_count > 0,
                'text' => $texts[$unit->id] ?? null,
                ...$this->schedule($unit->reviewState, $today),
            ]),
        ]);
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

    private function summary(AddedScripture $added): string
    {
        $parts = [];

        if ($added->newUnits > 0) {
            $parts[] = $added->newUnits.' '.Str::plural('verse', $added->newUnits);
        }

        if ($added->newPassages > 0) {
            $parts[] = $added->newPassages.' '.Str::plural('passage', $added->newPassages);
        }

        return $parts === []
            ? 'Those are already in your library.'
            : 'Added '.implode(' and ', $parts).'.';
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}

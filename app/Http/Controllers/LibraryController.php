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
use App\Library\StarterText;
use App\Library\UnitText;
use App\Models\Attempt;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use App\Services\Esv\EsvRequestFailed;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LibraryController extends Controller
{
    public function index(Request $request, LibraryTree $tree): Response
    {
        $user = $this->user($request);

        return Inertia::render('library/index', [
            'bible' => $tree->bible($user),
            'texts' => $tree->texts($user),
        ]);
    }

    /**
     * Adding something: Bible verses by reference or by browsing, or a text,
     * pasted in or started from a creed or catechism (§4.4, §4.5).
     */
    public function add(Request $request): Response
    {
        return Inertia::render('library/add', [
            'tab' => in_array($request->query('tab'), ['creeds', 'own'], true) ? $request->query('tab') : 'bible',
            'references' => $request->string('references')->limit(200, '')->toString(),
            'translations' => Translation::available()->orderBy('code')->get(['id', 'code', 'name']),
            'default_translation_id' => $this->user($request)->defaultTranslation()?->id,
            'books' => array_map(fn (Book $book) => [
                'number' => $book->value,
                'label' => $book->label(),
                'chapter_label' => $book->chapterLabel(),
                'verses' => array_map($book->verseCount(...), range(1, $book->chapterCount())),
            ], Book::cases()),
            'starters' => array_map(fn (StarterText $text) => [
                'slug' => $text->value,
                'title' => $text->title(),
                'kind' => $text->kind(),
                'description' => $text->description(),
                'cards' => count($text->items()),
            ], StarterText::cases()),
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

        return $this->added($added, $translation);
    }

    public function addRanges(AddVerseRangesRequest $request, AddScripture $add): RedirectResponse
    {
        $translation = Translation::findOrFail($request->integer('translation_id'));

        try {
            $added = $add->ranges($this->user($request), $translation, $request->verseRanges());
        } catch (EsvLimitExceeded $e) {
            throw ValidationException::withMessages(['ranges' => $e->getMessage()]);
        }

        return $this->added($added, $translation);
    }

    public function chapter(Request $request, Translation $translation, int $bookNumber, int $chapter, UnitText $text): Response
    {
        $book = Book::tryFrom($bookNumber);

        abort_unless($book?->hasChapter($chapter), 404);

        $user = $this->user($request);
        $units = $this->chapterUnits($user, $translation, $book, $chapter)->load(['reviewState', 'translation']);

        abort_if($units->isEmpty(), 404);

        $today = $user->today();
        $latest = Attempt::where('attemptable_type', 'unit')
            ->whereIn('attemptable_id', $units->pluck('id'))
            ->latest('id')
            ->get()
            ->unique('attemptable_id')
            ->keyBy('attemptable_id');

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
            'book' => $book->value,
            'chapter' => $chapter,
            'label' => VerseRange::labelVerses($book, $chapter, $units->pluck('verse')->map(intval(...))),
            'chapter_label' => VerseRange::wholeChapter($book, $chapter)->label(),
            'total' => $book->verseCount($chapter),
            'text_available' => $texts !== null,
            'threshold' => $user->threshold,
            'progress' => app(LibraryTree::class)->progress($units->all(), $today),
            'verses' => $units->map(fn (Unit $unit) => [
                'id' => $unit->id,
                'verse' => $unit->verse,
                'text' => $texts[$unit->id] ?? null,
                'status' => $this->status($unit),
                'due_on' => $unit->reviewState?->due_on,
                'is_due' => $unit->reviewState !== null && $unit->reviewState->due_on <= $today->date,
                'last_score' => isset($latest[$unit->id]) ? (int) round($latest[$unit->id]->accuracy) : null,
            ])->values(),
        ]);
    }

    public function destroyChapter(Request $request, Translation $translation, int $bookNumber, int $chapter, LibraryItems $items): RedirectResponse
    {
        $book = Book::tryFrom($bookNumber) ?? abort(404);
        $units = $this->chapterUnits($this->user($request), $translation, $book, $chapter);

        abort_if($units->isEmpty(), 404);

        $items->deleteUnits(array_values($units->all()));

        Inertia::flash('toast', ['type' => 'success', 'message' => VerseRange::labelVerses($book, $chapter, $units->pluck('verse')->map(intval(...))).' is out of your library.']);

        return to_route('library.index');
    }

    public function destroyVerse(Request $request, Unit $unit, LibraryItems $items): RedirectResponse
    {
        abort_unless($unit->user_id === $this->user($request)->id && $unit->isScripture(), 404);

        $label = $unit->verseRange()?->label();
        $remaining = Unit::where('user_id', $unit->user_id)->where('translation_id', $unit->translation_id)
            ->where('book', $unit->book)->where('chapter', $unit->chapter)->whereKeyNot($unit->id)->exists();

        $items->deleteUnits([$unit]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$label} is out of your library."]);

        return $remaining ? back() : to_route('library.index');
    }

    /**
     * @return Collection<int, Unit>
     */
    private function chapterUnits(User $user, Translation $translation, Book $book, int $chapter): Collection
    {
        return Unit::active()->where([
            'user_id' => $user->id,
            'translation_id' => $translation->id,
            'book' => $book->value,
            'chapter' => $chapter,
        ])->orderBy('verse')->get();
    }

    private function status(Unit $unit): string
    {
        return match (true) {
            $unit->reviewState === null => 'new',
            $unit->reviewState->isMature() => 'memorized',
            default => 'learning',
        };
    }

    /**
     * Go to what was added: its chapter if it's all in one, or the library.
     */
    private function added(AddedScripture $added, Translation $translation): RedirectResponse
    {
        $count = count($added->units);
        $message = match (true) {
            $added->newUnits === 0 => 'Those are already in your library.',
            default => 'Added '.$added->newUnits.' '.Str::plural('verse', $added->newUnits).'.',
        };

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        $chapters = collect($added->units)->map(fn (Unit $unit) => "{$unit->book?->value}:{$unit->chapter}")->unique();

        if ($count > 0 && $chapters->count() === 1) {
            $first = $added->units[0];

            return to_route('library.chapter', ['translation' => $translation->code, 'bookNumber' => $first->book?->value, 'chapter' => $first->chapter]);
        }

        return to_route('library.index');
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}

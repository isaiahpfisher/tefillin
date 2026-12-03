<?php

namespace App\Library;

use App\Bible\Book;
use App\Bible\VerseRange;
use App\Models\Document;
use App\Models\ReviewState;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use App\Support\PracticeDay;

/**
 * The library page (§4.6): the Bible by translation, book and chapter, then
 * the user's texts. Each chapter and text says how far along it is.
 */
class LibraryTree
{
    /**
     * @return list<array{code: string, name: string, books: list<array{number: int, label: string, chapters: list<array<string, mixed>>}>}>
     */
    public function bible(User $user): array
    {
        $today = $user->today();
        $units = $user->units()->active()->whereNotNull('translation_id')->with('reviewState')->get();
        $translations = Translation::whereIn('id', $units->pluck('translation_id')->unique())->orderBy('code')->get();
        $tree = [];

        foreach ($translations as $translation) {
            $books = [];

            foreach ($units->where('translation_id', $translation->id)->groupBy('book') as $bookNumber => $bookUnits) {
                $book = Book::from((int) $bookNumber);
                $chapters = [];

                foreach ($bookUnits->groupBy('chapter')->sortKeys() as $chapter => $chapterUnits) {
                    $chapters[] = [
                        'chapter' => (int) $chapter,
                        'label' => VerseRange::labelVerses($book, (int) $chapter, $chapterUnits->pluck('verse')->map(intval(...))),
                        'total' => $book->verseCount((int) $chapter),
                        ...$this->progress($chapterUnits->all(), $today),
                    ];
                }

                $books[(int) $bookNumber] = ['number' => (int) $bookNumber, 'label' => $book->label(), 'chapters' => $chapters];
            }

            ksort($books);
            $tree[] = ['code' => $translation->code, 'name' => $translation->name, 'books' => array_values($books)];
        }

        return $tree;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function texts(User $user): array
    {
        $today = $user->today();

        return array_values($user->documents()
            ->with(['sections.units' => fn ($query) => $query->active()->with('reviewState')])
            ->orderBy('title')
            ->get()
            ->map(fn (Document $document) => [
                'id' => $document->id,
                'title' => $document->title,
                'sections' => $document->sections->filter(fn ($section) => $section->units->isNotEmpty())->count(),
                ...$this->progress($document->sections->flatMap->units->all(), $today),
            ])
            ->all());
    }

    /**
     * How many verses or cards there are, and how many are new, learning,
     * memorized (an interval of three weeks or more), and due.
     *
     * @param  array<Unit>  $units
     * @return array{items: int, new: int, learning: int, memorized: int, due: int}
     */
    public function progress(array $units, PracticeDay $today): array
    {
        $counts = ['items' => count($units), 'new' => 0, 'learning' => 0, 'memorized' => 0, 'due' => 0];

        foreach ($units as $unit) {
            $state = $unit->reviewState;

            match (true) {
                $state === null => $counts['new']++,
                $state->interval_days > ReviewState::MATURE_AFTER_DAYS => $counts['memorized']++,
                default => $counts['learning']++,
            };

            if ($state !== null && $state->due_on <= $today->date) {
                $counts['due']++;
            }
        }

        return $counts;
    }
}

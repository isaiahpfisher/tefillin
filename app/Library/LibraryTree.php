<?php

namespace App\Library;

use App\Bible\Book;
use App\Bible\VerseRange;
use App\Models\Passage;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;

/**
 * The fixed library tree (§4.6): translation → book → chapter, with counts.
 * Verses load a chapter at a time, so a whole Bible stays a small payload.
 */
class LibraryTree
{
    /**
     * @return list<array{code: string, name: string, books: list<array{label: string, chapters: list<array{chapter: int, book: int, label: string, verses: int, passages: int}>}>}>
     */
    public function for(User $user): array
    {
        $verses = $this->counts(Unit::class, $user);
        $passages = $this->counts(Passage::class, $user);
        $tree = [];

        foreach (Translation::orderBy('code')->get() as $translation) {
            $books = [];

            foreach ($verses[$translation->id] ?? [] as $bookNumber => $chapters) {
                $book = Book::from($bookNumber);
                ksort($chapters);
                $rows = [];

                foreach ($chapters as $chapter => $count) {
                    $rows[] = [
                        'chapter' => $chapter,
                        'book' => $bookNumber,
                        'label' => VerseRange::wholeChapter($book, $chapter)->label(),
                        'verses' => $count,
                        'passages' => $passages[$translation->id][$bookNumber][$chapter] ?? 0,
                    ];
                }

                $books[$bookNumber] = ['label' => $book->label(), 'chapters' => $rows];
            }

            if ($books !== []) {
                ksort($books);
                $tree[] = ['code' => $translation->code, 'name' => $translation->name, 'books' => array_values($books)];
            }
        }

        return $tree;
    }

    /**
     * @param  class-string<Unit|Passage>  $model
     * @return array<int, array<int, array<int, int>>> Translation id => book number => chapter => count.
     */
    private function counts(string $model, User $user): array
    {
        $rows = $model::query()
            ->active()
            ->where('user_id', $user->id)
            ->whereNotNull('translation_id')
            ->selectRaw('translation_id, book, chapter, count(*) as total')
            ->groupBy('translation_id', 'book', 'chapter')
            ->toBase()
            ->get();

        $counts = [];

        foreach ($rows as $row) {
            $counts[(int) $row->translation_id][(int) $row->book][(int) $row->chapter] = (int) $row->total;
        }

        return $counts;
    }
}

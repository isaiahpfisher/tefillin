<?php

namespace App\Bible;

use InvalidArgumentException;

/**
 * A contiguous run of verses within one chapter.
 */
final readonly class VerseRange
{
    public function __construct(
        public Book $book,
        public int $chapter,
        public int $from,
        public int $to,
    ) {
        if (! $book->hasChapter($chapter)) {
            throw new InvalidArgumentException("{$book->label()} has no chapter {$chapter}.");
        }

        if ($from < 1 || $to > $book->verseCount($chapter) || $from > $to) {
            throw new InvalidArgumentException("Invalid verses {$from}–{$to} for {$book->label()} {$chapter}.");
        }
    }

    public static function wholeChapter(Book $book, int $chapter): self
    {
        return new self($book, $chapter, 1, $book->verseCount($chapter));
    }

    /**
     * Some verses of one chapter, in runs: "Genesis 1:1", "Genesis 1:1–5",
     * "Genesis 1:1, 3, 5–7", or "Genesis 1" once every verse is there.
     *
     * @param  iterable<int>  $verses
     */
    public static function labelVerses(Book $book, int $chapter, iterable $verses): string
    {
        $verses = array_values(array_unique(is_array($verses) ? $verses : iterator_to_array($verses, false)));
        sort($verses);

        if ($verses === [] || count($verses) === $book->verseCount($chapter)) {
            return self::wholeChapter($book, $chapter)->label();
        }

        $runs = [];
        $start = $end = $verses[0];

        foreach (array_slice($verses, 1) as $verse) {
            if ($verse === $end + 1) {
                $end = $verse;

                continue;
            }

            $runs[] = [$start, $end];
            $start = $end = $verse;
        }

        $runs[] = [$start, $end];
        $first = (new self($book, $chapter, $runs[0][0], $runs[0][1]))->label();
        $rest = array_map(fn (array $run) => $run[0] === $run[1] ? (string) $run[0] : "{$run[0]}–{$run[1]}", array_slice($runs, 1));

        return implode(', ', [$first, ...$rest]);
    }

    public function verseCount(): int
    {
        return $this->to - $this->from + 1;
    }

    public function isSingleVerse(): bool
    {
        return $this->from === $this->to;
    }

    public function isWholeChapter(): bool
    {
        return $this->from === 1 && $this->to === $this->book->verseCount($this->chapter);
    }

    /**
     * @return list<int>
     */
    public function verses(): array
    {
        return range($this->from, $this->to);
    }

    /**
     * "Romans 8:28–39", "Psalm 23", "John 3:16", "Jude 3".
     */
    public function label(): string
    {
        $book = $this->book;

        if ($book->isSingleChapter()) {
            return match (true) {
                $this->isWholeChapter() => $book->label(),
                $this->isSingleVerse() => "{$book->label()} {$this->from}",
                default => "{$book->label()} {$this->from}–{$this->to}",
            };
        }

        $prefix = "{$book->chapterLabel()} {$this->chapter}";

        return match (true) {
            $this->isWholeChapter() => $prefix,
            $this->isSingleVerse() => "{$prefix}:{$this->from}",
            default => "{$prefix}:{$this->from}–{$this->to}",
        };
    }
}

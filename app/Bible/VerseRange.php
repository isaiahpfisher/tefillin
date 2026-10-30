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

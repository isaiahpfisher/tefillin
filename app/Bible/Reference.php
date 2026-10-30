<?php

namespace App\Bible;

/**
 * One parsed reference (one `;`-separated segment of user input), split
 * into a verse range per chapter (§4.4).
 */
final readonly class Reference
{
    /**
     * @param  list<VerseRange>  $ranges
     */
    public function __construct(
        public string $input,
        public Book $book,
        public array $ranges,
    ) {}

    /**
     * A single verse becomes a unit with no passage (§4.4).
     */
    public function isSingleVerse(): bool
    {
        return count($this->ranges) === 1 && $this->ranges[0]->isSingleVerse();
    }

    public function verseCount(): int
    {
        return array_sum(array_map(fn (VerseRange $range) => $range->verseCount(), $this->ranges));
    }
}

<?php

namespace App\Bible;

/**
 * Crossway's per-request limit: no more than 500 verses or half of a book,
 * whichever is less (§4.3). Applied to every ESV passage, since a passage
 * is fetched in one request.
 */
final class EsvLimit
{
    public const MAX_VERSES = 500;

    public static function maxVerses(Book $book): int
    {
        return min(self::MAX_VERSES, intdiv($book->totalVerses(), 2));
    }

    public static function allows(VerseRange $range): bool
    {
        return $range->verseCount() <= self::maxVerses($range->book);
    }

    /**
     * A user-facing explanation, or null if the range is within the limit.
     */
    public static function violation(VerseRange $range): ?string
    {
        if (self::allows($range)) {
            return null;
        }

        $max = self::maxVerses($range->book);
        $why = $max === self::MAX_VERSES ? 'the ESV limit' : "half of {$range->book->label()}";

        return "{$range->label()} is {$range->verseCount()} verses. ESV passages can be at most {$max} verses ({$why}).";
    }
}

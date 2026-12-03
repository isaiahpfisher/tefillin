<?php

namespace App\Bible;

/**
 * Crossway's per-request limit: no more than 500 verses or half of a book,
 * whichever is less, except in books of one or two chapters (§4.3). The same
 * numbers limit how much ESV text one page may show.
 *
 * No chapter of a longer book is over half of it, so a whole chapter is
 * always allowed, and a recitation never covers more than one (§6.1).
 */
final class EsvLimit
{
    public const MAX_VERSES = 500;

    public static function maxVerses(Book $book): int
    {
        $half = $book->chapterCount() <= 2 ? $book->totalVerses() : intdiv($book->totalVerses(), 2);

        return min(self::MAX_VERSES, $half);
    }

    public static function allows(VerseRange $range): bool
    {
        return $range->verseCount() <= self::maxVerses($range->book);
    }
}

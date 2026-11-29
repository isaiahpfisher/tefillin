<?php

namespace App\Bible;

/**
 * Verses in the standard numbering that the ESV moves to a footnote, so its
 * API returns no text for them.
 */
final class EsvOmissions
{
    private const VERSES = [
        'Matthew 17:21', 'Matthew 18:11', 'Matthew 23:14',
        'Mark 7:16', 'Mark 9:44', 'Mark 9:46', 'Mark 11:26', 'Mark 15:28',
        'Luke 17:36', 'Luke 23:17', 'John 5:4',
        'Acts 8:37', 'Acts 15:34', 'Acts 24:7', 'Acts 28:29',
        'Romans 16:24',
    ];

    public static function includes(Book $book, int $chapter, int $verse): bool
    {
        return in_array("{$book->label()} {$chapter}:{$verse}", self::VERSES, true);
    }

    /**
     * A user-facing explanation if the range is one verse the ESV leaves out.
     */
    public static function violation(VerseRange $range): ?string
    {
        return $range->isSingleVerse() && self::includes($range->book, $range->chapter, $range->from)
            ? "The ESV doesn’t include {$range->label()}."
            : null;
    }
}

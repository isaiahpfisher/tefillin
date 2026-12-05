<?php

namespace App\Bible;

/**
 * Parses typed references like "Rom 8:28–39; Ps 23; John 1:1–14" (§4.4).
 *
 * Supported forms per segment:
 *   Book                 whole book
 *   Book 8               whole chapter (a verse in single-chapter books)
 *   Book 1–3             chapter range (a verse range in single-chapter books)
 *   Book 8:28            single verse
 *   Book 8:28–39         verse range
 *   Book 7:24–8:2        range across chapters, split per chapter
 *   Book 3:16,18         several verses, or several chapters ("Book 23, 24")
 *
 * A segment with no book uses the one before it ("Rom 8:28; 12:1–2").
 */
final class ReferenceParser
{
    /**
     * @return list<Reference>
     *
     * @throws InvalidReference
     */
    public static function parse(string $input): array
    {
        $references = [];
        $previous = null;

        foreach (explode(';', $input) as $segment) {
            // A comma before another book separates references, as a semicolon does.
            foreach (preg_split('/,(?=[^,]*[a-z])/i', $segment) ?: [] as $part) {
                $part = trim($part, " \t\n\r,");

                if ($part !== '') {
                    $references[] = $previous = self::parseSegment($part, $previous?->book);
                }
            }
        }

        if ($references === []) {
            throw new InvalidReference('', 'Enter at least one reference.');
        }

        return $references;
    }

    /**
     * @param  Book|null  $previous  The book of the reference before this one, if any.
     */
    private static function parseSegment(string $segment, ?Book $previous): Reference
    {
        // Unify dashes and allow "John 3.16" for "John 3:16".
        $normalized = (string) preg_replace('/\s*[-–—]\s*/u', '-', $segment);
        $normalized = (string) preg_replace('/(\d)\.(\d)/', '$1:$2', $normalized);

        if (preg_match('/^(?<book>.*?[a-z].*?)\s*(?<numbers>\d[\d\s:,\-]*)?$/iu', $normalized, $m)) {
            $book = Book::find($m['book'])
                ?? throw new InvalidReference($segment, "Unknown book “{$m['book']}”.", noBook: true);
            $numbers = $m['numbers'] ?? '';
        } elseif ($previous !== null && preg_match('/^\d[\d\s:,\-]*$/', $normalized)) {
            $book = $previous;
            $numbers = $normalized;
        } else {
            throw new InvalidReference($segment, 'Start with a book name, like “Romans 8:28”.', noBook: true);
        }

        return new Reference($segment, $book, self::list($segment, $book, (string) preg_replace('/\s+/', '', $numbers)));
    }

    /**
     * After a verse, a bare number is another verse in the same chapter
     * ("3:16,18"). Otherwise it's another chapter ("23, 24").
     *
     * @return list<VerseRange>
     */
    private static function list(string $segment, Book $book, string $numbers): array
    {
        $ranges = [];
        $chapter = null;

        foreach (explode(',', $numbers) as $part) {
            if ($chapter !== null && ! str_contains($part, ':')) {
                $part = "{$chapter}:{$part}";
            }

            $added = self::ranges($segment, $book, $part);
            array_push($ranges, ...$added);
            $last = end($added);
            $chapter = $last !== false && (str_contains($part, ':') || $book->isSingleChapter()) ? $last->chapter : null;
        }

        return $ranges;
    }

    /**
     * @return list<VerseRange>
     */
    private static function ranges(string $segment, Book $book, string $numbers): array
    {
        if ($numbers === '') {
            return self::chapters($segment, $book, 1, $book->chapterCount());
        }

        // In single-chapter books a bare number is a verse ("Jude 3").
        if ($book->isSingleChapter() && preg_match('/^(\d+)(?:-(\d+))?$/', $numbers, $m)) {
            return [self::range($segment, $book, 1, (int) $m[1], (int) ($m[2] ?? $m[1]))];
        }

        return match (true) {
            (bool) preg_match('/^(\d+)(?:-(\d+))?$/', $numbers, $m) => self::chapters($segment, $book, (int) $m[1], (int) ($m[2] ?? $m[1])),
            (bool) preg_match('/^(\d+):(\d+)(?:-(\d+))?$/', $numbers, $m) => [self::range($segment, $book, (int) $m[1], (int) $m[2], (int) ($m[3] ?? $m[2]))],
            (bool) preg_match('/^(\d+):(\d+)-(\d+):(\d+)$/', $numbers, $m) => self::acrossChapters($segment, $book, (int) $m[1], (int) $m[2], (int) $m[3], (int) $m[4]),
            default => throw new InvalidReference($segment, 'Couldn’t read the chapter and verse numbers.'),
        };
    }

    /**
     * @return list<VerseRange>
     */
    private static function chapters(string $segment, Book $book, int $first, int $last): array
    {
        self::assertChapter($segment, $book, $first);
        self::assertChapter($segment, $book, $last);
        self::assertOrdered($segment, $first, $last);

        return array_map(
            fn (int $chapter) => VerseRange::wholeChapter($book, $chapter),
            range($first, $last),
        );
    }

    /**
     * @return list<VerseRange>
     */
    private static function acrossChapters(string $segment, Book $book, int $startChapter, int $startVerse, int $endChapter, int $endVerse): array
    {
        if ($startChapter === $endChapter) {
            return [self::range($segment, $book, $startChapter, $startVerse, $endVerse)];
        }

        self::assertChapter($segment, $book, $startChapter);
        self::assertChapter($segment, $book, $endChapter);
        self::assertOrdered($segment, $startChapter, $endChapter);

        $ranges = [self::range($segment, $book, $startChapter, $startVerse, $book->verseCount($startChapter))];

        for ($chapter = $startChapter + 1; $chapter < $endChapter; $chapter++) {
            $ranges[] = VerseRange::wholeChapter($book, $chapter);
        }

        $ranges[] = self::range($segment, $book, $endChapter, 1, $endVerse);

        return $ranges;
    }

    private static function range(string $segment, Book $book, int $chapter, int $from, int $to): VerseRange
    {
        self::assertChapter($segment, $book, $chapter);
        self::assertOrdered($segment, $from, $to);

        $max = $book->verseCount($chapter);

        if ($from < 1 || $to > $max) {
            $name = $book->isSingleChapter() ? $book->label() : "{$book->chapterLabel()} {$chapter}";

            throw new InvalidReference($segment, "{$name} has {$max} verses.");
        }

        return new VerseRange($book, $chapter, $from, $to);
    }

    private static function assertChapter(string $segment, Book $book, int $chapter): void
    {
        if (! $book->hasChapter($chapter)) {
            $count = $book->chapterCount();

            throw new InvalidReference($segment, "{$book->label()} has {$count} ".($count === 1 ? 'chapter.' : 'chapters.'));
        }
    }

    private static function assertOrdered(string $segment, int $start, int $end): void
    {
        if ($end < $start) {
            throw new InvalidReference($segment, 'The range ends before it starts.');
        }
    }
}

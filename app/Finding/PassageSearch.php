<?php

namespace App\Finding;

use App\Bible\Book;
use App\Bible\EsvOmissions;
use App\Bible\InvalidReference;
use App\Bible\Reference;
use App\Bible\ReferenceParser;
use App\Bible\VerseRange;
use App\Library\UnitText;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use App\Services\Esv\EsvRequestFailed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Finds passages for a description typed in place of a reference (§4.4).
 *
 * Claude suggests references; nothing it says is shown as scripture. Each
 * reference is checked by the reference parser, and its text comes from our
 * verses or the ESV API, so the user sees exactly what they'd add. Only the
 * references are cached, never any text (§4.3).
 *
 * @phpstan-import-type Found from VerseFinder
 *
 * @phpstan-type Passage array{
 *     label: string,
 *     why: string,
 *     ranges: list<array{book: int, chapter: int, from: int, to: int}>,
 *     verses: list<array{chapter: int, number: int, text: string}>|null,
 *     verse_count: int,
 *     in_library: bool,
 * }
 * @phpstan-type Search array{status: 'found'|'none'|'failed'|'limited', message: string|null, passages: list<Passage>}
 */
class PassageSearch
{
    public const MAX_LENGTH = 200;

    public const MAX_PASSAGES = 6;

    /** About the longest chapter people memorize whole. Psalm 119 and whole books are dropped. */
    public const MAX_VERSES = 60;

    /** Searches Claude answers, per user per hour. Repeated searches are cached and free. */
    public const PER_HOUR = 20;

    private const CACHE_DAYS = 7;

    public function __construct(
        private VerseFinder $finder,
        private UnitText $text,
    ) {}

    /**
     * Whether descriptions can be searched at all. Under Cohere they can't,
     * so a typed description gets the reference parser's error instead.
     */
    public function available(): bool
    {
        return ! $this->finder instanceof NoVerseFinder;
    }

    public static function normalize(string $request): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $request)), 0, self::MAX_LENGTH);
    }

    /**
     * @return Search
     */
    public function for(User $user, string $request, Translation $translation): array
    {
        $request = self::normalize($request);

        if ($request === '') {
            return self::result('none', 'Type a reference, or what you’re looking for.');
        }

        $key = 'find-verses:'.hash('sha256', mb_strtolower($request));

        /** @var Found|null $found */
        $found = Cache::get($key);

        if ($found === null) {
            $limit = "find-verses:{$user->id}";

            if (RateLimiter::tooManyAttempts($limit, self::PER_HOUR)) {
                return self::result('limited', 'You’ve searched a lot this hour. Type a reference, or try again later.');
            }

            RateLimiter::hit($limit, 3600);

            try {
                $found = $this->finder->find($request);
            } catch (FindingFailed $e) {
                report($e);

                return self::result('failed', 'Couldn’t search just now.');
            }

            Cache::put($key, $found, now()->addDays(self::CACHE_DAYS));
        }

        $passages = $this->passages($user, $translation, $found['passages']);

        if ($passages === []) {
            return self::result('none', $found['message'] !== '' ? $found['message'] : 'No passages found for that. Try a reference like Ephesians 6.');
        }

        return ['status' => 'found', 'message' => null, 'passages' => $passages];
    }

    /**
     * Keep the references that parse, aren't too long, and don't overlap one
     * before them, then add their text.
     *
     * @param  list<array{reference: string, why: string}>  $suggested
     * @return list<Passage>
     */
    private function passages(User $user, Translation $translation, array $suggested): array
    {
        $passages = [];
        $seen = [];

        foreach ($suggested as $suggestion) {
            if (count($passages) >= self::MAX_PASSAGES) {
                break;
            }

            try {
                $references = ReferenceParser::parse($suggestion['reference']);
            } catch (InvalidReference) {
                continue;
            }

            $ranges = array_merge(...array_map(fn (Reference $reference) => $reference->ranges, $references));
            $verses = $this->verseNumbers($translation, $ranges);

            if ($verses === [] || count($verses) > self::MAX_VERSES || array_intersect_key($verses, $seen) !== []) {
                continue;
            }

            $seen += $verses;

            $passages[] = [
                'label' => self::label($references),
                'why' => $suggestion['why'],
                'ranges' => array_map(fn (VerseRange $range) => [
                    'book' => $range->book->value,
                    'chapter' => $range->chapter,
                    'from' => $range->from,
                    'to' => $range->to,
                ], $ranges),
                'verses' => $this->text($translation, $ranges, $verses),
                'verse_count' => count($verses),
                'in_library' => $this->inLibrary($user, $translation, $ranges, count($verses)),
            ];
        }

        return $passages;
    }

    /**
     * Every verse in the ranges, less those the ESV leaves out.
     *
     * @param  list<VerseRange>  $ranges
     * @return array<string, array{VerseRange, int}> Keyed "book:chapter:verse".
     */
    private function verseNumbers(Translation $translation, array $ranges): array
    {
        $verses = [];

        foreach ($ranges as $range) {
            foreach ($range->verses() as $verse) {
                if (! ($translation->isEsv() && EsvOmissions::includes($range->book, $range->chapter, $verse))) {
                    $verses["{$range->book->value}:{$range->chapter}:{$verse}"] = [$range, $verse];
                }
            }
        }

        return $verses;
    }

    /**
     * @param  list<VerseRange>  $ranges
     * @param  array<string, array{VerseRange, int}>  $verses
     * @return list<array{chapter: int, number: int, text: string}>|null Null if the text couldn't be fetched.
     */
    private function text(Translation $translation, array $ranges, array $verses): ?array
    {
        $texts = [];

        try {
            foreach ($ranges as $range) {
                $chapter = "{$range->book->value}:{$range->chapter}";
                $texts[$chapter] = ($texts[$chapter] ?? []) + $this->text->forRange($translation, $range);
            }
        } catch (EsvRequestFailed $e) {
            report($e);

            return null;
        }

        $lines = [];

        foreach ($verses as [$range, $verse]) {
            $text = $texts["{$range->book->value}:{$range->chapter}"][$verse] ?? null;

            if ($text === null) {
                return null;
            }

            $lines[] = ['chapter' => $range->chapter, 'number' => $verse, 'text' => $text];
        }

        return $lines;
    }

    /**
     * @param  list<VerseRange>  $ranges
     */
    private function inLibrary(User $user, Translation $translation, array $ranges, int $count): bool
    {
        $have = 0;

        foreach ($ranges as $range) {
            $have += Unit::where([
                'user_id' => $user->id,
                'translation_id' => $translation->id,
                'book' => $range->book->value,
                'chapter' => $range->chapter,
            ])->whereBetween('verse', [$range->from, $range->to])->count();
        }

        return $have >= $count;
    }

    /**
     * "Ephesians 6:10–18", "Romans 7:24–8:2", "John 3:16, 18".
     *
     * @param  list<Reference>  $references
     */
    public static function label(array $references): string
    {
        return implode('; ', array_map(fn (Reference $reference) => self::referenceLabel($reference->book, $reference->ranges), $references));
    }

    /**
     * @param  list<VerseRange>  $ranges
     */
    private static function referenceLabel(Book $book, array $ranges): string
    {
        $first = $ranges[0];
        $last = $ranges[count($ranges) - 1];
        $chapters = array_unique(array_map(fn (VerseRange $range) => $range->chapter, $ranges));

        if (count($chapters) === 1) {
            return VerseRange::labelVerses($book, $first->chapter, array_merge(...array_map(fn (VerseRange $range) => $range->verses(), $ranges)));
        }

        if (self::contiguous($ranges)) {
            if ($first->from === 1 && $last->isWholeChapter()) {
                return "{$book->chapterLabel()} {$first->chapter}–{$last->chapter}";
            }

            return "{$book->chapterLabel()} {$first->chapter}:{$first->from}–{$last->chapter}:{$last->to}";
        }

        return implode('; ', array_map(fn (VerseRange $range) => $range->label(), $ranges));
    }

    /**
     * Whether the ranges run on from one chapter into the next with no gap.
     *
     * @param  list<VerseRange>  $ranges
     */
    private static function contiguous(array $ranges): bool
    {
        for ($i = 1; $i < count($ranges); $i++) {
            $previous = $ranges[$i - 1];
            $range = $ranges[$i];

            if ($range->chapter !== $previous->chapter + 1 || $range->from !== 1 || $previous->to !== $previous->book->verseCount($previous->chapter)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  'none'|'failed'|'limited'  $status
     * @return Search
     */
    private static function result(string $status, string $message): array
    {
        return ['status' => $status, 'message' => $message, 'passages' => []];
    }
}

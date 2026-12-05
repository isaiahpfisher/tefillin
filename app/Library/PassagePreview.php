<?php

namespace App\Library;

use App\Bible\EsvOmissions;
use App\Bible\InvalidReference;
use App\Bible\Reference;
use App\Bible\ReferenceParser;
use App\Bible\VerseRange;
use App\Finding\PassageSearch;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use App\Services\Esv\EsvRequestFailed;

/**
 * What a typed reference would add, shown before it's added (§4.4): its
 * label, how many verses, and their text, so a typo shows before it's saved.
 * ESV text is fetched for the preview and never stored (§4.3).
 *
 * @phpstan-type Preview array{
 *     status: 'passage',
 *     label: string,
 *     verse_count: int,
 *     verses: list<array{chapter: int, number: int, text: string}>|null,
 *     in_library: bool,
 * }|array{status: 'description'}|array{status: 'invalid', message: string}
 */
class PassagePreview
{
    /** Longer passages are counted but their text isn't shown. */
    public const MAX_VERSES = 60;

    public function __construct(private UnitText $text) {}

    /**
     * @return Preview
     */
    public function for(User $user, string $input, Translation $translation): array
    {
        try {
            $references = ReferenceParser::parse($input);
        } catch (InvalidReference $e) {
            // No book at all, so it may be a description, like "armor of God".
            return $e->noBook ? ['status' => 'description'] : ['status' => 'invalid', 'message' => $e->getMessage()];
        }

        /** @var list<VerseRange> $ranges */
        $ranges = array_merge(...array_map(fn (Reference $reference) => $reference->ranges, $references));

        if ($translation->isEsv()) {
            $violations = array_values(array_filter(array_map(EsvOmissions::violation(...), $ranges)));

            if ($violations !== []) {
                return ['status' => 'invalid', 'message' => implode(' ', $violations)];
            }
        }

        $verses = $this->verseNumbers($translation, $ranges);

        return [
            'status' => 'passage',
            'label' => PassageSearch::label($references),
            'verse_count' => count($verses),
            'verses' => count($verses) <= self::MAX_VERSES ? $this->text($translation, $ranges, $verses) : null,
            'in_library' => $this->inLibrary($user, $translation, $verses),
        ];
    }

    /**
     * Every verse in the ranges, in order, less those the ESV leaves out.
     *
     * @param  list<VerseRange>  $ranges
     * @return list<array{VerseRange, int}>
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

        return array_values($verses);
    }

    /**
     * @param  list<VerseRange>  $ranges
     * @param  list<array{VerseRange, int}>  $verses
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
     * Whether every verse is already in the library.
     *
     * @param  list<array{VerseRange, int}>  $verses
     */
    private function inLibrary(User $user, Translation $translation, array $verses): bool
    {
        if ($verses === []) {
            return false;
        }

        $byChapter = [];

        foreach ($verses as [$range, $verse]) {
            $byChapter["{$range->book->value}:{$range->chapter}"][] = $verse;
        }

        $have = 0;

        foreach ($byChapter as $chapter => $numbers) {
            [$book, $number] = array_map(intval(...), explode(':', $chapter));
            $have += Unit::active()->where([
                'user_id' => $user->id,
                'translation_id' => $translation->id,
                'book' => $book,
                'chapter' => $number,
            ])->whereIn('verse', $numbers)->count();
        }

        return $have === count($verses);
    }
}

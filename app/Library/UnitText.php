<?php

namespace App\Library;

use App\Bible\EsvLimit;
use App\Bible\VerseRange;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\Verse;
use App\Services\Esv\EsvClient;
use App\Services\Esv\EsvRequestFailed;

/**
 * Resolves the recitation text for units:
 *
 * - Public-domain scripture from the `verses` table.
 * - ESV from the ESV API, held in memory only and never stored (§4.3).
 * - Cards of a text from their own recitation text.
 *
 * Scripture is fetched one chapter at a time, so a passage costs one query
 * or one ESV request rather than one per verse.
 */
class UnitText
{
    public function __construct(private EsvClient $esv) {}

    /**
     * @throws MissingUnitText
     * @throws EsvRequestFailed
     */
    public function for(Unit $unit): string
    {
        return $this->forUnits([$unit])[$unit->id];
    }

    /**
     * @param  iterable<Unit>  $units
     * @return array<int, string> Unit id => text.
     *
     * @throws MissingUnitText
     * @throws EsvRequestFailed
     */
    public function forUnits(iterable $units): array
    {
        $texts = [];
        $chapters = [];

        foreach ($units as $unit) {
            if (! $unit->isScripture()) {
                $texts[$unit->id] = $unit->recitation_text ?? throw MissingUnitText::for($unit);

                continue;
            }

            $range = $unit->verseRange() ?? throw MissingUnitText::for($unit);
            $chapters["{$unit->translation_id}:{$range->book->value}:{$range->chapter}"][] = [$unit, $range->from];
        }

        foreach ($chapters as $group) {
            $verses = $this->chapterText($group);

            foreach ($group as [$unit, $verse]) {
                $texts[$unit->id] = $verses[$verse] ?? throw MissingUnitText::for($unit);
            }
        }

        return $texts;
    }

    /**
     * Fetch the verses needed from one translation's chapter.
     *
     * @param  non-empty-list<array{Unit, int}>  $group  Units and their verse numbers, all in the same translation, book, and chapter.
     * @return array<int, string> Verse number => text.
     */
    private function chapterText(array $group): array
    {
        $first = $group[0][0];
        $range = $first->verseRange() ?? throw MissingUnitText::for($first);
        $numbers = array_column($group, 1);
        $translation = $first->translation ?? throw MissingUnitText::for($first);
        $verses = $this->forRange($translation, new VerseRange($range->book, $range->chapter, min($numbers), max($numbers)));

        return array_intersect_key($verses, array_flip($numbers));
    }

    /**
     * The text of a run of verses in one chapter, such as a passage being
     * previewed before it's added (§4.4). ESV text is fetched, never stored.
     *
     * @return array<int, string> Verse number => text. A verse the translation leaves out is missing.
     *
     * @throws EsvRequestFailed
     */
    public function forRange(Translation $translation, VerseRange $range): array
    {
        if ($translation->isEsv()) {
            // Crossway's per-request limit. A chapter is always within it.
            if (! EsvLimit::allows($range)) {
                throw new EsvRequestFailed("{$range->book->label()} {$range->chapter} is more ESV text than one request may fetch.");
            }

            return $this->esv->verses($range->book->label(), $range->chapter, $range->from, $range->to);
        }

        return Verse::where('translation_id', $translation->id)
            ->where('book', $range->book)
            ->where('chapter', $range->chapter)
            ->whereBetween('verse', [$range->from, $range->to])
            ->pluck('text', 'verse')
            ->all();
    }
}

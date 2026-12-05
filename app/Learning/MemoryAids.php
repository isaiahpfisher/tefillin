<?php

namespace App\Learning;

use App\Models\MemoryAid;
use App\Models\Unit;
use App\Recitation\RecitationPrompts;

/**
 * Memory aids for the verses and cards being learned (§6.6). Stored ones are
 * reused while their text is unchanged; the rest are written in one request.
 * An aid for ESV API text is never stored, as the text itself isn't (§4.3).
 *
 * @phpstan-import-type Aid from MemoryAidWriter
 */
class MemoryAids
{
    /** A chapter can be long, such as Psalm 119. Past this, the rest go without. */
    public const MAX_WRITTEN = 12;

    public function __construct(private MemoryAidWriter $writer) {}

    /**
     * @param  list<Unit>  $units
     * @param  array<int, string>  $texts  Each unit's text, by id.
     * @return array<int, Aid|null> By unit id; null where there's no aid.
     */
    public function for(array $units, array $texts): array
    {
        $aids = array_fill_keys(array_map(fn (Unit $unit) => $unit->id, $units), null);

        $stored = MemoryAid::whereIn('unit_id', array_keys($aids))->get()->keyBy('unit_id');
        $missing = [];

        foreach ($units as $unit) {
            $text = $texts[$unit->id] ?? null;

            if ($text === null) {
                continue;
            }

            $aid = $stored->get($unit->id);

            if ($aid !== null && $aid->text_hash === self::hash($text)) {
                $aids[$unit->id] = $aid->aid;
            } elseif (count($missing) < self::MAX_WRITTEN) {
                $missing[] = $unit;
            }
        }

        if ($missing === []) {
            return $aids;
        }

        try {
            $written = $this->writer->write(array_map(fn (Unit $unit) => [
                'label' => self::label($unit),
                'text' => $texts[$unit->id],
            ], $missing));
        } catch (MemoryAidFailed $e) {
            report($e);

            return $aids;
        }

        foreach ($missing as $index => $unit) {
            $aid = $written[$index] ?? null;

            if ($aid === null) {
                continue;
            }

            $aids[$unit->id] = $aid;

            if ($unit->translation?->isEsv() !== true) {
                MemoryAid::updateOrCreate(['unit_id' => $unit->id], ['text_hash' => self::hash($texts[$unit->id]), 'aid' => $aid]);
            }
        }

        return $aids;
    }

    /**
     * As the judge is told, such as "John 3:16 (KJV)" or a card's question.
     */
    private static function label(Unit $unit): string
    {
        $label = RecitationPrompts::forUnit($unit);
        $code = $unit->translationCode();

        return $code === null ? $label : "{$label} ({$code})";
    }

    private static function hash(string $text): string
    {
        return hash('sha256', $text);
    }
}

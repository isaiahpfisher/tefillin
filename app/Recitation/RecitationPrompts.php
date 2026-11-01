<?php

namespace App\Recitation;

use App\Bible\VerseRange;
use App\Models\Passage;
use App\Models\Unit;

/**
 * What the user sees before and during a recitation (§6.2). Never the text.
 */
final class RecitationPrompts
{
    /**
     * @param  list<Unit>  $units
     */
    public static function title(array $units, ?Passage $passage): string
    {
        if ($passage !== null) {
            return $passage->label();
        }

        if ($units === []) {
            return 'Recite from memory';
        }

        if (count($units) === 1) {
            return self::forUnit($units[0]);
        }

        $first = $units[0];
        $last = $units[array_key_last($units)];

        if ($first->book !== null && $first->chapter !== null && $first->verse !== null && $last->verse !== null) {
            return (new VerseRange($first->book, $first->chapter, $first->verse, $last->verse))->label();
        }

        return $first->section->title ?? $first->section->document->title ?? 'Recite from memory';
    }

    /**
     * A custom unit's prompt is optional, so fall back to where it's from.
     */
    public static function forUnit(Unit $unit): string
    {
        return $unit->promptText()
            ?? $unit->section->title
            ?? $unit->section->document->title
            ?? 'Recite from memory';
    }
}

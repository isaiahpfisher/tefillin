<?php

namespace App\Recitation;

use App\Bible\InvalidReference;
use App\Bible\ReferenceParser;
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

        $from = self::reference($first);
        $to = self::reference($last);

        if ($from !== null && $to !== null && $from->book === $to->book && $from->chapter === $to->chapter && $from->from <= $to->from) {
            return (new VerseRange($from->book, $from->chapter, $from->from, $to->from))->label();
        }

        if ($first->prompt !== null) {
            return "{$first->prompt} + ".(count($units) - 1).' more';
        }

        return self::place($first)."s {$first->position}–{$last->position}";
    }

    /**
     * A custom unit's prompt is optional, so fall back to where it's from, and
     * which part of it if there are several. Never any of its text.
     */
    public static function forUnit(Unit $unit): string
    {
        $prompt = $unit->promptText();

        if ($prompt !== null) {
            return $prompt;
        }

        if ($unit->section === null) {
            return 'Recite from memory';
        }

        $isOneOfSeveral = $unit->position > 1
            || Unit::active()->where('section_id', $unit->section_id)->whereKeyNot($unit->id)->exists();

        return $isOneOfSeveral
            ? self::place($unit)." {$unit->position}"
            : $unit->section->title ?? self::source($unit);
    }

    /**
     * The prompts to answer one at a time, or none if there's nothing to
     * answer and the text is recited straight through (§6.2). A card without
     * a prompt among others that have one is null.
     *
     * @param  list<Unit>  $units
     * @return list<string|null>
     */
    public static function cards(array $units): array
    {
        $prompts = array_map(self::question(...), $units);

        return array_filter($prompts, fn (?string $prompt) => $prompt !== null) === [] ? [] : $prompts;
    }

    /**
     * A custom unit's prompt, unless it only says which verse this is. A
     * reference isn't a question, so those verses are recited straight
     * through like any others.
     */
    public static function question(Unit $unit): ?string
    {
        return $unit->isScripture() || self::reference($unit) !== null ? null : $unit->prompt;
    }

    /**
     * The verse a custom unit's prompt refers to, such as "Psalm 1:1".
     */
    public static function reference(Unit $unit): ?VerseRange
    {
        // Without a verse number, "Ruth" or "Job" could be a question.
        if ($unit->isScripture() || preg_match('/\d\s*$/', $unit->prompt ?? '') !== 1) {
            return null;
        }

        try {
            $references = ReferenceParser::parse((string) $unit->prompt);
        } catch (InvalidReference) {
            return null;
        }

        return count($references) === 1 && $references[0]->isSingleVerse() ? $references[0]->ranges[0] : null;
    }

    /**
     * Where a custom unit is from, such as the name of its catechism.
     */
    public static function source(Unit $unit): string
    {
        return $unit->section->document->title ?? 'Recite from memory';
    }

    private static function place(Unit $unit): string
    {
        return ($unit->section->title ?? self::source($unit)).', part';
    }
}

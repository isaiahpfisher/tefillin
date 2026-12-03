<?php

namespace App\Library;

use App\Bible\EsvOmissions;
use App\Bible\InvalidReference;
use App\Bible\ReferenceParser;
use App\Bible\VerseRange;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Adds verses to a user's library (§4.4), from typed references or ones
 * picked by browsing. Every verse is its own item with its own schedule,
 * filed under its book and chapter. A range or a whole chapter is just its
 * verses, and can be recited together.
 *
 * Verses already there are reused, so adding the same reference twice
 * changes nothing. Input is validated in full before anything is written.
 */
class AddScripture
{
    /**
     * @throws InvalidReference
     * @throws EsvLimitExceeded
     */
    public function __invoke(User $user, Translation $translation, string $input): AddedScripture
    {
        $ranges = [];

        foreach (ReferenceParser::parse($input) as $reference) {
            array_push($ranges, ...$reference->ranges);
        }

        return $this->ranges($user, $translation, $ranges);
    }

    /**
     * @param  list<VerseRange>  $ranges
     *
     * @throws EsvLimitExceeded
     */
    public function ranges(User $user, Translation $translation, array $ranges): AddedScripture
    {
        if ($translation->isEsv()) {
            $violations = array_values(array_filter(array_map(
                fn (VerseRange $range) => EsvOmissions::violation($range),
                $ranges,
            )));

            if ($violations !== []) {
                throw new EsvLimitExceeded($violations);
            }
        }

        return DB::transaction(function () use ($user, $translation, $ranges) {
            $units = [];
            $newUnits = 0;

            foreach ($ranges as $range) {
                [$rangeUnits, $created] = $this->ensureUnits($user, $translation, $range);
                array_push($units, ...$rangeUnits);
                $newUnits += $created;
            }

            return new AddedScripture($units, $newUnits);
        });
    }

    /**
     * @return array{list<Unit>, int} The range's units in verse order, and how many were new.
     */
    private function ensureUnits(User $user, Translation $translation, VerseRange $range): array
    {
        $key = [
            'user_id' => $user->id,
            'translation_id' => $translation->id,
            'book' => $range->book->value,
            'chapter' => $range->chapter,
        ];
        $now = now();
        $verses = array_values(array_filter(
            $range->verses(),
            fn (int $verse) => ! ($translation->isEsv() && EsvOmissions::includes($range->book, $range->chapter, $verse)),
        ));

        $created = Unit::insertOrIgnore(array_map(
            fn (int $verse) => [...$key, 'verse' => $verse, 'created_at' => $now, 'updated_at' => $now],
            $verses,
        ));

        $query = Unit::where($key)->whereBetween('verse', [$range->from, $range->to]);

        return [array_values($query->orderBy('verse')->get()->all()), $created];
    }
}

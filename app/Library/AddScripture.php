<?php

namespace App\Library;

use App\Bible\EsvLimit;
use App\Bible\EsvOmissions;
use App\Bible\InvalidReference;
use App\Bible\ReferenceParser;
use App\Bible\VerseRange;
use App\Models\Passage;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Adds typed references to a user's library (§4.4):
 *
 * | Addition                    | Result                              |
 * | --------------------------- | ----------------------------------- |
 * | Single verse                | One unit, no passage                |
 * | Verse range within chapter  | One passage                         |
 * | Whole chapter               | One passage                         |
 * | Whole book                  | One passage per chapter             |
 * | Range crossing chapters     | Split into one passage per chapter  |
 *
 * A one-verse piece of a split range (the "7:25" in "Rom 7:25–8:2") is
 * treated like any single verse: a unit with no passage, since a one-verse
 * passage would only duplicate the unit's schedule.
 *
 * Existing units and passages are reused (and unarchived), so adding the
 * same reference twice changes nothing. Input is validated in full before
 * anything is written.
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
                fn (VerseRange $range) => EsvLimit::violation($range) ?? EsvOmissions::violation($range),
                $ranges,
            )));

            if ($violations !== []) {
                throw new EsvLimitExceeded($violations);
            }
        }

        return DB::transaction(function () use ($user, $translation, $ranges) {
            $units = [];
            $passages = [];
            $newUnits = 0;
            $newPassages = 0;

            foreach ($ranges as $range) {
                [$rangeUnits, $created] = $this->ensureUnits($user, $translation, $range);
                array_push($units, ...$rangeUnits);
                $newUnits += $created;

                if (count($rangeUnits) > 1) {
                    $passage = $this->ensurePassage($user, $translation, $range, $rangeUnits);
                    $passages[] = $passage;
                    $newPassages += $passage->wasRecentlyCreated ? 1 : 0;
                }
            }

            return new AddedScripture($units, $passages, $newUnits, $newPassages);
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
        (clone $query)->whereNotNull('archived_at')->update(['archived_at' => null]);

        return [array_values($query->orderBy('verse')->get()->all()), $created];
    }

    /**
     * @param  list<Unit>  $units
     */
    private function ensurePassage(User $user, Translation $translation, VerseRange $range, array $units): Passage
    {
        $passage = Passage::firstOrCreate([
            'user_id' => $user->id,
            'translation_id' => $translation->id,
            'book' => $range->book,
            'chapter' => $range->chapter,
            'start_verse' => $range->from,
            'end_verse' => $range->to,
        ]);

        if ($passage->archived_at !== null) {
            $passage->forceFill(['archived_at' => null])->save();
        }

        $positions = [];

        foreach ($units as $index => $unit) {
            $positions[$unit->id] = ['position' => $index + 1];
        }

        $passage->units()->sync($positions);

        return $passage;
    }
}

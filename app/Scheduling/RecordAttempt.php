<?php

namespace App\Scheduling;

use App\Grading\GradedPassage;
use App\Grading\GradedRecitation;
use App\Grading\GradingSettings;
use App\Grading\Meaning\MeaningCheck;
use App\Grading\Meaning\MeaningResult;
use App\Grading\WordDiff;
use App\Models\Attempt;
use App\Models\Passage;
use App\Models\Unit;
use App\Support\PracticeDay;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Saves a graded recitation and updates the schedules it affects, together.
 * Only call this with a graded result: a transcription failure is never
 * recorded and leaves the schedule untouched (§5.9).
 */
class RecordAttempt
{
    public function __construct(private Scheduler $scheduler) {}

    /**
     * @param  MeaningResult|null  $meaning  Meaning mode's verdict on this unit.
     */
    public function forUnit(Unit $unit, GradedRecitation $result, GradingSettings $settings, string $targetText, string $transcript, ?CarbonInterface $at = null, ?MeaningResult $meaning = null): Attempt
    {
        return DB::transaction(function () use ($unit, $result, $settings, $targetText, $transcript, $at, $meaning) {
            $attempt = $this->save($unit, $result, $settings, $targetText, $transcript, null, $at, $meaning);
            $this->scheduler->record($unit, $result->grade, $at);

            return $attempt;
        });
    }

    /**
     * Every unit in the run is graded and rescheduled individually, and the
     * passage gets its own grade and schedule (§5.8).
     *
     * @param  list<Unit>  $units  In passage order, matching $result->units.
     * @param  list<string>  $unitTexts  In the same order.
     * @param  MeaningCheck|null  $meaning  Meaning mode's verdicts, matching $result.
     */
    public function forPassage(Passage $passage, array $units, GradedPassage $result, GradingSettings $settings, array $unitTexts, string $transcript, ?CarbonInterface $at = null, ?MeaningCheck $meaning = null): Attempt
    {
        if (count($units) !== count($result->units) || count($units) !== count($unitTexts)) {
            throw new InvalidArgumentException('Each unit in the passage needs its text and result.');
        }

        return DB::transaction(function () use ($passage, $units, $result, $settings, $unitTexts, $transcript, $at, $meaning) {
            $parent = $this->save($passage, $result->passage, $settings, implode("\n", $unitTexts), $transcript, null, $at, $meaning?->passage);
            $this->scheduler->record($passage, $result->passage->grade, $at);

            foreach ($units as $index => $unit) {
                $this->save($unit, $result->units[$index], $settings, $unitTexts[$index], null, $parent, $at, $meaning?->units[$index]);
                $this->scheduler->record($unit, $result->units[$index]->grade, $at);
            }

            return $parent;
        });
    }

    private function save(Unit|Passage $item, GradedRecitation $result, GradingSettings $settings, string $targetText, ?string $transcript, ?Attempt $parent, ?CarbonInterface $at, ?MeaningResult $meaning = null): Attempt
    {
        return $item->attempts()->create([
            'user_id' => $item->user_id,
            'parent_attempt_id' => $parent?->id,
            'translation_id' => $item->translation_id,
            'strictness' => $settings->strictness,
            'threshold' => $settings->threshold,
            'accuracy' => $result->accuracy,
            'grade' => $result->grade,
            'errors' => $result->errors,
            'target_words' => $result->targetWords,
            'transcript' => $transcript,
            // The word diffs hold what's needed to show an ESV attempt (§4.3).
            'target_text' => $item->translation?->isEsv() === true ? null : $targetText,
            'word_diffs' => array_map($this->diffToArray(...), $result->diffs),
            'meaning' => $meaning?->toArray(),
            'practiced_on' => PracticeDay::containing($at ?? now(), $item->user->timezone)->date,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function diffToArray(WordDiff $diff): array
    {
        return [
            'status' => $diff->status->value,
            'target_index' => $diff->targetIndex,
            'target' => $diff->target,
            'spoken' => $diff->spoken,
            'counts' => $diff->counts,
            'forgiveness' => $diff->forgiveness?->value,
        ];
    }
}

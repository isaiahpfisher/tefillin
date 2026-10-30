<?php

namespace App\Scheduling;

use App\Grading\GradedPassage;
use App\Grading\GradedRecitation;
use App\Grading\GradingSettings;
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

    public function forUnit(Unit $unit, GradedRecitation $result, GradingSettings $settings, string $targetText, string $transcript, ?CarbonInterface $at = null): Attempt
    {
        return DB::transaction(function () use ($unit, $result, $settings, $targetText, $transcript, $at) {
            $attempt = $this->save($unit, $result, $settings, $targetText, $transcript, null, $at);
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
     */
    public function forPassage(Passage $passage, array $units, GradedPassage $result, GradingSettings $settings, array $unitTexts, string $transcript, ?CarbonInterface $at = null): Attempt
    {
        if (count($units) !== count($result->units) || count($units) !== count($unitTexts)) {
            throw new InvalidArgumentException('Each unit in the passage needs its text and result.');
        }

        return DB::transaction(function () use ($passage, $units, $result, $settings, $unitTexts, $transcript, $at) {
            $parent = $this->save($passage, $result->passage, $settings, implode("\n", $unitTexts), $transcript, null, $at);
            $this->scheduler->record($passage, $result->passage->grade, $at);

            foreach ($units as $index => $unit) {
                $this->save($unit, $result->units[$index], $settings, $unitTexts[$index], null, $parent, $at);
                $this->scheduler->record($unit, $result->units[$index]->grade, $at);
            }

            return $parent;
        });
    }

    private function save(Unit|Passage $item, GradedRecitation $result, GradingSettings $settings, string $targetText, ?string $transcript, ?Attempt $parent, ?CarbonInterface $at): Attempt
    {
        $storeText = $item->translation?->isEsv() !== true;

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
            'target_text' => $storeText ? $targetText : null,
            'word_diffs' => array_map(fn (WordDiff $diff) => $this->diffToArray($diff, $storeText), $result->diffs),
            'practiced_on' => PracticeDay::containing($at ?? now(), $item->user->timezone)->date,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function diffToArray(WordDiff $diff, bool $storeText): array
    {
        return [
            'status' => $diff->status->value,
            'target_index' => $diff->targetIndex,
            'target' => $storeText ? $diff->target : null,
            'spoken' => $diff->spoken,
            'counts' => $diff->counts,
            'forgiveness' => $diff->forgiveness?->value,
        ];
    }
}

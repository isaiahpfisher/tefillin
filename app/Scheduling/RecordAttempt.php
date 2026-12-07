<?php

namespace App\Scheduling;

use App\Enums\Grade;
use App\Grading\Judge\Note;
use App\Grading\Judge\Verdict;
use App\Models\Attempt;
use App\Models\Unit;
use App\Support\PracticeDay;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Saves a graded recitation of a verse or card and updates its schedule,
 * together. Only call this with a graded result: a transcription or grading
 * failure is never recorded and leaves the schedule untouched (§5.9).
 */
class RecordAttempt
{
    public function __construct(private Scheduler $scheduler) {}

    /**
     * @param  float  $score  The judge's score after hints, 0–100.
     * @param  int  $threshold  The score needed to pass.
     * @param  list<string>  $hinted  Words revealed by hints.
     */
    public function forUnit(Unit $unit, Verdict $verdict, float $score, int $threshold, string $targetText, array $hinted = [], ?CarbonInterface $at = null): Attempt
    {
        $grade = Grade::forScore($score, $threshold);

        return DB::transaction(function () use ($unit, $verdict, $score, $threshold, $targetText, $hinted, $at, $grade) {
            $attempt = $unit->attempts()->create([
                'user_id' => $unit->user_id,
                'translation_id' => $unit->translation_id,
                'threshold' => $threshold,
                'accuracy' => round($score, 1),
                'grade' => $grade,
                'transcript' => $verdict->said,
                // The notes quote only the words that differ, which is all
                // that's kept of ESV text (§4.3).
                'target_text' => $unit->translation?->isEsv() === true ? null : $targetText,
                'summary' => $verdict->summary,
                'heresy' => $verdict->heresy,
                'notes' => array_map(fn (Note $note) => $note->toArray(), $verdict->notes),
                'hinted' => $hinted,
                'practiced_on' => PracticeDay::containing($at ?? now(), $unit->user->timezone)->date,
            ]);

            $scheduled = $this->scheduler->apply($unit, $grade, $at);

            $attempt->update([
                'counted' => $scheduled->counted,
                'interval_before' => $scheduled->intervalBefore,
                'interval_after' => $scheduled->state->interval_days,
            ]);

            return $attempt;
        });
    }
}

<?php

namespace App\Scheduling;

use App\Enums\Grade;
use App\Models\Passage;
use App\Models\ReviewState;
use App\Models\Unit;
use App\Support\PracticeDay;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Applies a grade to an item's schedule. Every recitation counts, including
 * free practice before an item is due (§3.2).
 *
 * Time is measured in the user's practice days, so a review at 1 AM belongs
 * to the day before and a time zone change can't produce a negative gap.
 */
class Scheduler
{
    public function __construct(private Fsrs $fsrs) {}

    public function record(Unit|Passage $item, Grade $grade, ?CarbonInterface $at = null): ReviewState
    {
        $day = PracticeDay::containing($at ?? now(), $item->user->timezone);

        return DB::transaction(function () use ($item, $grade, $day) {
            // Locked so practicing on two devices can't lose a review (§9.2).
            $state = $item->reviewState()->lockForUpdate()->first();

            $memory = $this->fsrs->review(
                $state?->memoryState(),
                $grade,
                $state === null ? 0 : $this->daysBetween($state->last_reviewed_on, $day->date),
            );
            $interval = $this->fsrs->interval($memory->stability);

            $attributes = [
                'user_id' => $item->user_id,
                'stability' => $memory->stability,
                'difficulty' => $memory->difficulty,
                'interval_days' => $interval,
                'last_reviewed_on' => $day->date,
                'due_on' => CarbonImmutable::parse($day->date, 'UTC')->addDays($interval)->toDateString(),
                'reviews' => ($state === null ? 0 : $state->reviews) + 1,
            ];

            if ($state === null) {
                return $item->reviewState()->create($attributes);
            }

            $state->update($attributes);

            return $state;
        });
    }

    /**
     * The edit screen's "Reset schedule": the item starts fresh on its next
     * recitation (§4.5). History is kept.
     */
    public function reset(Unit|Passage $item): void
    {
        $item->reviewState()->delete();
    }

    private function daysBetween(string $from, string $to): int
    {
        return max(0, (int) CarbonImmutable::parse($from, 'UTC')->diffInDays(CarbonImmutable::parse($to, 'UTC')));
    }
}

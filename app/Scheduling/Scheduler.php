<?php

namespace App\Scheduling;

use App\Enums\Grade;
use App\Models\ReviewState;
use App\Models\Unit;
use App\Support\PracticeDay;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Applies a grade to an item's schedule (§3.2). The first recitation each day
 * counts, including free practice before an item is due. Later ones that day
 * are practice: they're recorded but leave the schedule alone, so reciting a
 * verse over and over doesn't push it further away.
 *
 * Time is measured in the user's practice days, so a review at 1 AM belongs
 * to the day before and a time zone change can't produce a negative gap.
 */
class Scheduler
{
    public function __construct(private Fsrs $fsrs) {}

    public function record(Unit $item, Grade $grade, ?CarbonInterface $at = null): ReviewState
    {
        return $this->apply($item, $grade, $at)->state;
    }

    public function apply(Unit $item, Grade $grade, ?CarbonInterface $at = null): Scheduled
    {
        $day = PracticeDay::containing($at ?? now(), $item->user->timezone);

        return DB::transaction(function () use ($item, $grade, $day) {
            // Locked so practicing on two devices can't lose a review (§9.2).
            $state = $item->reviewState()->lockForUpdate()->first();

            if ($state !== null && $state->last_reviewed_on === $day->date) {
                return new Scheduled($state, false, $state->interval_days);
            }

            $memory = $this->fsrs->review(
                $state?->memoryState(),
                $grade,
                $state === null ? 0 : $this->daysBetween($state->last_reviewed_on, $day->date),
            );
            $interval = $this->fsrs->interval($memory->stability, $item->user->review_pace->retention());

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
                return new Scheduled($item->reviewState()->create($attributes), true, null);
            }

            $before = $state->interval_days;
            $state->update($attributes);

            return new Scheduled($state, true, $before);
        });
    }

    /**
     * The edit screen's "Reset schedule": the item starts fresh on its next
     * recitation (§4.5). History is kept.
     */
    public function reset(Unit $item): void
    {
        $item->reviewState()->delete();
    }

    private function daysBetween(string $from, string $to): int
    {
        return max(0, (int) CarbonImmutable::parse($from, 'UTC')->diffInDays(CarbonImmutable::parse($to, 'UTC')));
    }
}

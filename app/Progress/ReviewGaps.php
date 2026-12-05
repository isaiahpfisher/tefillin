<?php

namespace App\Progress;

use App\Models\Attempt;
use App\Models\Unit;
use Carbon\CarbonImmutable;

/**
 * The days between a verse or card's reviews, the point of spaced repetition
 * made visible (§3.2, §8.2). Only recitations that moved the schedule count:
 * a second one the same day is practice.
 */
class ReviewGaps
{
    /**
     * Each gap ends with a recitation, whose grade says whether the gap was
     * too long. The next gap is from today until the verse is due.
     *
     * @return array{gaps: list<array{days: int, grade: string, practiced_on: string}>, next_due_in: int|null}
     */
    public function for(Unit $unit, CarbonImmutable $today): array
    {
        $counted = $unit->attempts()
            ->where('counted', true)
            ->orderBy('practiced_on')
            ->orderBy('id')
            ->get(['id', 'practiced_on', 'grade']);

        $gaps = [];
        $previous = null;

        foreach ($counted as $attempt) {
            /** @var Attempt $attempt */
            $day = CarbonImmutable::parse($attempt->practiced_on)->startOfDay();

            if ($previous !== null) {
                $gaps[] = [
                    'days' => (int) $previous->diffInDays($day),
                    'grade' => $attempt->grade->value,
                    'practiced_on' => $day->toDateString(),
                ];
            }

            $previous = $day;
        }

        $due = $unit->reviewState?->due_on;

        return [
            'gaps' => $gaps,
            'next_due_in' => $due === null ? null : max(0, (int) $today->startOfDay()->diffInDays(CarbonImmutable::parse($due)->startOfDay(), false)),
        ];
    }
}

<?php

namespace App\Progress;

use App\Models\Attempt;
use App\Models\Passage;
use App\Models\ReviewState;
use App\Models\Unit;
use App\Models\User;
use App\Recitation\RecitationPrompts;
use Carbon\CarbonImmutable;

/**
 * The overall progress view (§8.2).
 */
class OverallProgress
{
    private const CALENDAR_WEEKS = 52;

    private const RECENT_ATTEMPTS = 15;

    /**
     * @return array<string, mixed>
     */
    public function for(User $user): array
    {
        $today = CarbonImmutable::parse($user->today()->date);

        return [
            'memorized' => $this->memorized($user),
            'total_units' => $user->units()->active()->count(),
            'streak' => $this->streak($user, $today),
            'week' => $this->week($user, $today),
            'calendar' => $this->calendar($user, $today),
            'recent' => $this->recent($user),
        ];
    }

    /**
     * "Mature" units: an FSRS interval over 21 days.
     */
    private function memorized(User $user): int
    {
        return ReviewState::where('user_id', $user->id)
            ->where('reviewable_type', 'unit')
            ->where('interval_days', '>', ReviewState::MATURE_AFTER_DAYS)
            ->whereIn('reviewable_id', $user->units()->active()->select('id'))
            ->count();
    }

    /**
     * Consecutive practice days. Today still counts as in progress, so a
     * streak running through yesterday isn't broken yet.
     */
    private function streak(User $user, CarbonImmutable $today): int
    {
        $practiced = Attempt::where('user_id', $user->id)
            ->where('practiced_on', '<=', $today->toDateString())
            ->distinct()
            ->orderByDesc('practiced_on')
            ->pluck('practiced_on')
            ->map(fn (mixed $date) => CarbonImmutable::parse($date)->toDateString())
            ->flip();

        $day = $practiced->has($today->toDateString()) ? $today : $today->subDay();
        $streak = 0;

        while ($practiced->has($day->toDateString())) {
            $streak++;
            $day = $day->subDay();
        }

        return $streak;
    }

    /**
     * Reviews due on each of the next seven days. Anything overdue is due today.
     *
     * @return list<array{date: string, count: int}>
     */
    private function week(User $user, CarbonImmutable $today): array
    {
        $dates = ReviewState::where('user_id', $user->id)
            ->where('due_on', '<=', $today->addDays(6)->toDateString())
            ->where(fn ($query) => $query
                ->where(fn ($units) => $units->where('reviewable_type', 'unit')->whereIn('reviewable_id', $user->units()->active()->select('id')))
                ->orWhere(fn ($passages) => $passages->where('reviewable_type', 'passage')->whereIn('reviewable_id', $user->passages()->active()->select('id'))))
            ->pluck('due_on');

        $days = [];

        for ($offset = 0; $offset < 7; $offset++) {
            $date = $today->addDays($offset)->toDateString();

            $days[] = [
                'date' => $date,
                'count' => $dates->filter(fn (mixed $due) => $offset === 0
                    ? CarbonImmutable::parse($due)->toDateString() <= $date
                    : CarbonImmutable::parse($due)->toDateString() === $date)->count(),
            ];
        }

        return $days;
    }

    /**
     * Whole weeks from Sunday, ending with this week. A passage counts once,
     * rather than once for each of its verses.
     *
     * @return list<array{date: string, count: int|null}>
     */
    private function calendar(User $user, CarbonImmutable $today): array
    {
        $start = $today->startOfWeek(CarbonImmutable::SUNDAY)->subWeeks(self::CALENDAR_WEEKS - 1);

        $attempts = Attempt::where('user_id', $user->id)
            ->whereBetween('practiced_on', [$start->toDateString(), $today->toDateString()]);
        $date = fn (mixed $date) => CarbonImmutable::parse($date)->toDateString();

        $counts = (clone $attempts)->wholeRecitations()->pluck('practiced_on')->map($date)->countBy();

        // A day still counts if only verses from a deleted passage are left,
        // as it does for the streak.
        $practiced = $attempts->distinct()->pluck('practiced_on')->map($date)->flip();

        $days = [];

        for ($day = $start; $day <= $today->endOfWeek(CarbonImmutable::SATURDAY); $day = $day->addDay()) {
            $days[] = [
                'date' => $day->toDateString(),
                'count' => $day > $today ? null : (int) $counts->get($day->toDateString(), $practiced->has($day->toDateString()) ? 1 : 0),
            ];
        }

        return $days;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function recent(User $user): array
    {
        return array_values(Attempt::where('user_id', $user->id)
            ->wholeRecitations()
            ->with('attemptable')
            ->latest('id')
            ->limit(self::RECENT_ATTEMPTS)
            ->get()
            ->map(function (Attempt $attempt) {
                $item = $attempt->attemptable;

                return [
                    'id' => $attempt->id,
                    'kind' => $item instanceof Passage ? 'passage' : 'unit',
                    'item_id' => $attempt->attemptable_id,
                    'label' => match (true) {
                        $item instanceof Passage => $item->label(),
                        $item instanceof Unit => RecitationPrompts::forUnit($item),
                        default => 'Removed item',
                    },
                    'practiced_on' => CarbonImmutable::parse($attempt->practiced_on)->toDateString(),
                    'accuracy' => round($attempt->accuracy, 1),
                    'grade' => $attempt->grade->value,
                ];
            })
            ->all());
    }
}

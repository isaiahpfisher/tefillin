<?php

namespace App\Progress;

use App\Models\Attempt;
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

    private const RECENT_ATTEMPTS = 8;

    public function __construct(private ProgressHighlights $highlights) {}

    /**
     * @return array<string, mixed>
     */
    public function for(User $user): array
    {
        $today = CarbonImmutable::parse($user->today()->date);
        $streak = $this->streak($user, $today);
        $longest = $this->longestStreak($user);
        $started = ReviewState::where('user_id', $user->id)
            ->where('reviewable_type', 'unit')
            ->whereIn('reviewable_id', $user->units()->active()->select('id'))
            ->count();
        $memorized = $this->memorized($user);
        $total = $user->units()->active()->count();

        return [
            'memorized' => $memorized,
            'learning' => $started - $memorized,
            'new' => $total - $started,
            'total_units' => $total,
            'streak' => $streak,
            'longest_streak' => max($streak, $longest),
            'week' => $this->week($user, $today),
            'calendar' => $this->calendar($user, $today),
            'recent' => $this->recent($user),
            ...$this->highlights->for($user, $today, $streak, $longest),
        ];
    }

    /**
     * "Mature" units: an FSRS interval over 21 days.
     */
    public function memorized(User $user): int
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
    public function streak(User $user, CarbonImmutable $today): int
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
     * The most consecutive practice days ever.
     */
    private function longestStreak(User $user): int
    {
        $longest = 0;
        $run = 0;
        $previous = null;

        $days = Attempt::where('user_id', $user->id)->distinct()->orderBy('practiced_on')->pluck('practiced_on')
            ->map(fn (mixed $date) => CarbonImmutable::parse($date)->startOfDay());

        foreach ($days as $day) {
            $run = $previous !== null && $previous->addDay()->equalTo($day) ? $run + 1 : 1;
            $longest = max($longest, $run);
            $previous = $day;
        }

        return $longest;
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
            ->where('reviewable_type', 'unit')
            ->whereIn('reviewable_id', $user->units()->active()->select('id'))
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
     * Whole weeks from Sunday, ending with this week, with how many verses
     * and cards were recited each day.
     *
     * @return list<array{date: string, count: int|null}>
     */
    private function calendar(User $user, CarbonImmutable $today): array
    {
        $start = $today->startOfWeek(CarbonImmutable::SUNDAY)->subWeeks(self::CALENDAR_WEEKS - 1);

        $attempts = Attempt::where('user_id', $user->id)
            ->whereBetween('practiced_on', [$start->toDateString(), $today->toDateString()]);
        $date = fn (mixed $date) => CarbonImmutable::parse($date)->toDateString();

        $counts = $attempts->pluck('practiced_on')->map($date)->countBy();

        $days = [];

        for ($day = $start; $day <= $today->endOfWeek(CarbonImmutable::SATURDAY); $day = $day->addDay()) {
            $days[] = [
                'date' => $day->toDateString(),
                'count' => $day > $today ? null : (int) $counts->get($day->toDateString(), 0),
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
            ->with('attemptable')
            ->latest('id')
            ->limit(self::RECENT_ATTEMPTS)
            ->get()
            ->map(function (Attempt $attempt) {
                $item = $attempt->attemptable;

                return [
                    'id' => $attempt->id,
                    'item_id' => $attempt->attemptable_id,
                    'label' => $item instanceof Unit ? RecitationPrompts::forUnit($item) : 'Removed',
                    'practiced_on' => CarbonImmutable::parse($attempt->practiced_on)->toDateString(),
                    'accuracy' => (int) round($attempt->accuracy),
                    'grade' => $attempt->grade->value,
                ];
            })
            ->all());
    }
}

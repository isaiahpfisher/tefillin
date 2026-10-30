<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * A user's "day" for due dates, streaks, quotas, and the activity calendar.
 * It rolls over at 4:00 AM local time so late-night practice counts toward
 * the same day (§9.3).
 */
final readonly class PracticeDay
{
    public const ROLLOVER_HOUR = 4;

    /**
     * @param  string  $date  The calendar date this day is named for (Y-m-d).
     * @param  CarbonImmutable  $start  Inclusive, in UTC.
     * @param  CarbonImmutable  $end  Exclusive, in UTC.
     */
    private function __construct(
        public string $date,
        public string $timezone,
        public CarbonImmutable $start,
        public CarbonImmutable $end,
    ) {}

    /**
     * The practice day that contains the given moment.
     */
    public static function containing(CarbonInterface $moment, string $timezone): self
    {
        $local = CarbonImmutable::instance($moment)->setTimezone($timezone);

        // Compare wall-clock hours rather than subtracting a duration, so
        // DST transitions can't shift a moment onto the wrong date.
        $date = $local->hour < self::ROLLOVER_HOUR
            ? $local->subDay()->toDateString()
            : $local->toDateString();

        return self::of($date, $timezone);
    }

    /**
     * The practice day named for the given calendar date.
     */
    public static function of(string $date, string $timezone): self
    {
        $start = CarbonImmutable::parse($date, $timezone)->setTime(self::ROLLOVER_HOUR, 0);

        return new self(
            $start->toDateString(),
            $timezone,
            $start->utc(),
            $start->addDay()->utc(),
        );
    }

    public function contains(CarbonInterface $moment): bool
    {
        return $moment->greaterThanOrEqualTo($this->start) && $moment->lessThan($this->end);
    }

    public function previous(): self
    {
        return self::of(CarbonImmutable::parse($this->date)->subDay()->toDateString(), $this->timezone);
    }

    public function next(): self
    {
        return self::of(CarbonImmutable::parse($this->date)->addDay()->toDateString(), $this->timezone);
    }
}

<?php

namespace App\Scheduling;

use App\Enums\Grade;

/**
 * FSRS-6 with its default parameters, ported from the reference implementation
 * (https://github.com/open-spaced-repetition/py-fsrs, MIT) and checked against
 * its published test vectors.
 *
 * Differences from the reference's defaults, per the spec:
 *
 * - No learning or relearning steps: the first recitation sets the interval
 *   (§3.3), and every interval is at least one day.
 * - No fuzz, so adjacent verses graded alike come due together as a run (§7.1).
 * - A 95% recall target and a 180-day maximum interval, as word-for-word text
 *   is costly to forget and every verse should come back at least twice a
 *   year (§3.2). The reference's 90% and 100 years are kept for its tests.
 */
final class Fsrs
{
    private const W = [
        0.212, 1.2931, 2.3065, 8.2956, 6.4133, 0.8334, 3.0194, 0.001, 1.8722, 0.1666, 0.796,
        1.4835, 0.0614, 0.2629, 1.6483, 0.6014, 1.8729, 0.5425, 0.0912, 0.0658, 0.1542,
    ];

    public const DESIRED_RETENTION = 0.95;

    public const MAXIMUM_INTERVAL = 180;

    private const STABILITY_MIN = 0.001;

    public function __construct(private int $maximumInterval = self::MAXIMUM_INTERVAL) {}

    /**
     * The memory state after a review.
     *
     * @param  MemoryState|null  $state  Null on the first recitation.
     * @param  int  $elapsedDays  Whole days since the last review. Reviewing early is fine (§3.2).
     */
    public function review(?MemoryState $state, Grade $grade, int $elapsedDays): MemoryState
    {
        if ($state === null) {
            return new MemoryState(
                max(self::W[$grade->rating() - 1], self::STABILITY_MIN),
                $this->clampDifficulty($this->initialDifficulty($grade)),
            );
        }

        $stability = $elapsedDays < 1
            ? $this->sameDayStability($state->stability, $grade)
            : $this->nextStability($state, $this->retrievability($state->stability, $elapsedDays), $grade);

        return new MemoryState(
            max($stability, self::STABILITY_MIN),
            $this->nextDifficulty($state->difficulty, $grade),
        );
    }

    /**
     * Days until the next review.
     *
     * @param  float  $retention  The chance of recall to aim for when it comes back.
     */
    public function interval(float $stability, float $retention = self::DESIRED_RETENTION): int
    {
        $interval = (int) round($stability / self::factor() * ($retention ** (1 / self::decay()) - 1));

        return min(max($interval, 1), $this->maximumInterval);
    }

    /**
     * The estimated probability of recall after the given number of days.
     */
    public function retrievability(float $stability, int $elapsedDays): float
    {
        return (1 + self::factor() * max(0, $elapsedDays) / $stability) ** self::decay();
    }

    private function initialDifficulty(Grade $grade): float
    {
        return self::W[4] - exp(self::W[5] * ($grade->rating() - 1)) + 1;
    }

    private function clampDifficulty(float $difficulty): float
    {
        return min(max($difficulty, 1.0), 10.0);
    }

    private function nextDifficulty(float $difficulty, Grade $grade): float
    {
        $delta = -self::W[6] * ($grade->rating() - 3);
        $damped = $difficulty + (10.0 - $difficulty) * $delta / 9.0;

        return $this->clampDifficulty(self::W[7] * $this->initialDifficulty(Grade::Easy) + (1 - self::W[7]) * $damped);
    }

    private function sameDayStability(float $stability, Grade $grade): float
    {
        $increase = exp(self::W[17] * ($grade->rating() - 3 + self::W[18])) * $stability ** -self::W[19];

        return $stability * ($grade === Grade::Again ? $increase : max($increase, 1.0));
    }

    private function nextStability(MemoryState $state, float $retrievability, Grade $grade): float
    {
        $s = $state->stability;
        $d = $state->difficulty;

        if ($grade === Grade::Again) {
            return min(
                self::W[11] * $d ** -self::W[12] * (($s + 1) ** self::W[13] - 1) * exp((1 - $retrievability) * self::W[14]),
                $s / exp(self::W[17] * self::W[18]),
            );
        }

        $hardPenalty = $grade === Grade::Hard ? self::W[15] : 1;
        $easyBonus = $grade === Grade::Easy ? self::W[16] : 1;

        return $s * (1 + exp(self::W[8]) * (11 - $d) * $s ** -self::W[9] * (exp((1 - $retrievability) * self::W[10]) - 1) * $hardPenalty * $easyBonus);
    }

    private static function decay(): float
    {
        return -self::W[20];
    }

    private static function factor(): float
    {
        return 0.9 ** (1 / self::decay()) - 1;
    }
}

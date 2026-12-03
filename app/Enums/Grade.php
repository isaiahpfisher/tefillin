<?php

namespace App\Enums;

/**
 * The FSRS grades, banded relative to the passing score (§5.7).
 */
enum Grade: string
{
    case Again = 'again';
    case Hard = 'hard';
    case Good = 'good';
    case Easy = 'easy';

    /**
     * The FSRS rating number.
     */
    public function rating(): int
    {
        return match ($this) {
            self::Again => 1,
            self::Hard => 2,
            self::Good => 3,
            self::Easy => 4,
        };
    }

    /** A passing score from this percentage up is Good. Hard is only for lower ones. */
    public const GOOD_FROM = 90;

    /** From this score up is Easy: word-perfect, or only differences that don't count. */
    public const EASY_FROM = 98;

    /**
     * The grade for a score out of 100 (§5.7):
     *
     * | Grade | Score                                  |
     * | ----- | -------------------------------------- |
     * | Again | below the passing score                |
     * | Hard  | passing, below 90                      |
     * | Good  | 90 to below 98, and passing            |
     * | Easy  | 98 or more, and passing                |
     */
    public static function forScore(float $score, int $threshold): self
    {
        return match (true) {
            $score < $threshold => self::Again,
            $score >= self::EASY_FROM => self::Easy,
            $score >= self::GOOD_FROM => self::Good,
            default => self::Hard,
        };
    }

    /**
     * Uses integer arithmetic so band edges are exact (§5.7).
     */
    public static function for(int $correct, int $total, int $threshold): self
    {
        return match (true) {
            $correct * 100 < $threshold * $total => self::Again,
            $correct === $total => self::Easy,
            $correct * 100 >= self::GOOD_FROM * $total => self::Good,
            default => self::Hard,
        };
    }

    public function isBetterThan(self $other): bool
    {
        return $this->rating() > $other->rating();
    }
}

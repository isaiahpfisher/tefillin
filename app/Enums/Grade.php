<?php

namespace App\Enums;

/**
 * The FSRS grades, banded relative to the passing score (§5.7). Only Again,
 * Hard, and Good are given; Easy remains for older attempts and FSRS itself.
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

    /**
     * From this score up is Good: word-perfect, or only differences that
     * don't count. A passing score below it is Hard.
     */
    public const GOOD_FROM = 98;

    /**
     * The grade for a score out of 100 (§5.7):
     *
     * | Grade | Score                                       |
     * | ----- | ------------------------------------------- |
     * | Again | below the passing score                     |
     * | Hard  | passing, with slips (below 98)              |
     * | Good  | 98 or more, and passing: it was all there   |
     *
     * Easy is never given. FSRS treats it as a rare "too easy" bonus, and a
     * perfect recitation is the normal result here, so the bonus would
     * compound on every review and let a verse go for years (§3.2).
     */
    public static function forScore(float $score, int $threshold): self
    {
        return match (true) {
            $score < $threshold => self::Again,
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
            $correct * 100 >= self::GOOD_FROM * $total => self::Good,
            default => self::Hard,
        };
    }

    public function isBetterThan(self $other): bool
    {
        return $this->rating() > $other->rating();
    }
}

<?php

namespace App\Enums;

/**
 * The FSRS grades, banded relative to the accuracy threshold (§5.7).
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

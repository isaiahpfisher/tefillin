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

    /**
     * Uses integer arithmetic so band edges are exact: 39 of 40 words is
     * exactly 97.5%, the top of Hard at a 95% threshold.
     */
    public static function for(int $correct, int $total, int $threshold): self
    {
        return match (true) {
            $correct * 100 < $threshold * $total => self::Again,
            $correct === $total => self::Easy,
            $correct * 200 <= (100 + $threshold) * $total => self::Hard,
            default => self::Good,
        };
    }
}

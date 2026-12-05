<?php

namespace App\Enums;

/**
 * How often reviews come back (§3.2, §10): the chance of recall the schedule
 * aims for when a verse or card returns.
 */
enum ReviewPace: string
{
    case Standard = 'standard';
    case Often = 'often';

    public function retention(): float
    {
        return match ($this) {
            self::Standard => 0.95,
            self::Often => 0.97,
        };
    }
}

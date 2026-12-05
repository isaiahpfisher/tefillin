<?php

namespace App\Scheduling;

use App\Models\ReviewState;

/**
 * What a recitation did to an item's schedule.
 */
final readonly class Scheduled
{
    public function __construct(
        public ReviewState $state,
        /** False for a second recitation the same day, which is practice and leaves the schedule alone. */
        public bool $counted,
        /** The interval before this recitation, or null on the first. */
        public ?int $intervalBefore,
    ) {}
}

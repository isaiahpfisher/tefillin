<?php

namespace App\Scheduling;

final readonly class MemoryState
{
    /**
     * @param  float  $stability  Days until recall probability falls to 90%.
     * @param  float  $difficulty  From 1 (easiest) to 10 (hardest).
     */
    public function __construct(
        public float $stability,
        public float $difficulty,
    ) {}
}

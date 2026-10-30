<?php

namespace App\Grading;

use App\Enums\Strictness;
use InvalidArgumentException;

/**
 * The strictness and accuracy threshold an attempt is graded with.
 */
final readonly class GradingSettings
{
    /**
     * @param  int  $threshold  Accuracy percentage required to pass (§5.7).
     */
    public function __construct(
        public Strictness $strictness,
        public int $threshold,
    ) {
        if ($threshold < 1 || $threshold > 100) {
            throw new InvalidArgumentException("Threshold must be between 1 and 100, got {$threshold}.");
        }
    }

    /**
     * Combine settings by taking the stricter level and the higher threshold
     * independently, so no source's requirement is ever relaxed (§4.6).
     */
    public static function strictest(self $first, self ...$rest): self
    {
        return array_reduce($rest, fn (self $carry, self $settings) => new self(
            $settings->strictness->isStricterThan($carry->strictness) ? $settings->strictness : $carry->strictness,
            max($carry->threshold, $settings->threshold),
        ), $first);
    }
}

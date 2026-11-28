<?php

namespace App\Grading\Meaning;

/**
 * Cosine similarities, 0–1, one per pair in the order asked.
 */
final readonly class Similarities
{
    /**
     * @param  list<float>  $scores
     */
    public function __construct(
        public array $scores,
        public string $model,
    ) {}
}

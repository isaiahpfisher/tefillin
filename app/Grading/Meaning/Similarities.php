<?php

namespace App\Grading\Meaning;

/**
 * Meaning scores, 0–1, one per pair in the order asked.
 */
final readonly class Similarities
{
    /**
     * @param  list<float>  $scores  How well the two texts agree. A shorter version of a text agrees with it.
     * @param  list<float>|null  $covered  How well each attempt says all of its reference. Null if the service can't tell.
     */
    public function __construct(
        public array $scores,
        public string $model,
        public ?array $covered = null,
    ) {}
}

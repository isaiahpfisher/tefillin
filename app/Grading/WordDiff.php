<?php

namespace App\Grading;

use App\Enums\Forgiveness;
use App\Enums\WordStatus;

/**
 * One word of the word-level comparison stored with each attempt (§8.1).
 */
final readonly class WordDiff
{
    /**
     * @param  bool  $counts  Whether this word adds to the error count.
     */
    public function __construct(
        public WordStatus $status,
        public ?int $targetIndex,
        public ?string $target,
        public ?string $spoken,
        public bool $counts,
        public ?Forgiveness $forgiveness = null,
    ) {}
}

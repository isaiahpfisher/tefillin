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

    /**
     * The question, read aloud before its answer (§6.2).
     */
    public static function prompt(string $spoken): self
    {
        return new self(WordStatus::Inserted, null, null, $spoken, false, Forgiveness::Prompt);
    }

    /**
     * The same word, in a text that starts this many words further on.
     */
    public function movedBy(int $words): self
    {
        return $this->targetIndex === null
            ? $this
            : new self($this->status, $this->targetIndex + $words, $this->target, $this->spoken, $this->counts, $this->forgiveness);
    }
}

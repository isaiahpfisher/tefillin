<?php

namespace App\Grading\Meaning;

/**
 * One clause of a unit in Meaning mode. Start and end are indexes into the
 * graded target's tokens, the same as each word diff's target index.
 */
final readonly class ClauseResult
{
    /**
     * @param  float|null  $score  Cosine similarity, 0–1, when it was scored.
     * @param  string|null  $detail  The name missed, or the negation dropped or added.
     */
    public function __construct(
        public int $start,
        public int $end,
        public ClauseStatus $status,
        public ?float $score = null,
        public ?string $detail = null,
    ) {}

    public function withScore(float $score, float $threshold): self
    {
        return new self($this->start, $this->end, $score >= $threshold ? ClauseStatus::Passed : ClauseStatus::Failed, $score, $this->detail);
    }

    /**
     * @return array{start: int, end: int, status: string, score: float|null, detail: string|null}
     */
    public function toArray(): array
    {
        return [
            'start' => $this->start,
            'end' => $this->end,
            'status' => $this->status->value,
            'score' => $this->score === null ? null : round($this->score, 4),
            'detail' => $this->detail,
        ];
    }
}

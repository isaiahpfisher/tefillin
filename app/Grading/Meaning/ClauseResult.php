<?php

namespace App\Grading\Meaning;

/**
 * One clause of a unit in Meaning mode. Start and end are indexes into the
 * graded target's tokens, the same as each word diff's target index.
 */
final readonly class ClauseResult
{
    /**
     * @param  float|null  $score  How well it agrees with the target, 0–1, when it was scored.
     * @param  string|null  $detail  The name missed, or the negation dropped or added.
     * @param  float|null  $kept  The share of its meaning that was said, 0–1. Never less than
     *                            the share of its words. Null if the service couldn't tell.
     * @param  bool  $complete  Whether all of its meaning was said: no mistakes, or only rewording.
     */
    public function __construct(
        public int $start,
        public int $end,
        public ClauseStatus $status,
        public ?float $score = null,
        public ?string $detail = null,
        public ?float $kept = 1.0,
        public bool $complete = true,
    ) {}

    /**
     * A clause that was close enough on its words stays fine, whatever its
     * score, but only earns more than its words if the meaning agrees.
     *
     * @param  float|null  $covered  How much of it was said, 0–1. Null if the service can't tell.
     */
    public function withScore(float $score, ?float $covered, float $threshold): self
    {
        $agrees = $score >= $threshold;
        $isFine = $this->status === ClauseStatus::Fine;

        return new self(
            $this->start,
            $this->end,
            match (true) {
                $isFine => ClauseStatus::Fine,
                $agrees => ClauseStatus::Passed,
                default => ClauseStatus::Failed,
            },
            $score,
            $this->detail,
            match (true) {
                ! $agrees => $isFine ? $this->kept : 0.0,
                $covered === null => null,
                default => max((float) $this->kept, $covered),
            },
            $agrees && $covered !== null && $covered >= $threshold,
        );
    }

    /**
     * @return array{start: int, end: int, status: string, score: float|null, detail: string|null, kept: float|null, complete: bool}
     */
    public function toArray(): array
    {
        return [
            'start' => $this->start,
            'end' => $this->end,
            'status' => $this->status->value,
            'score' => $this->score === null ? null : round($this->score, 4),
            'detail' => $this->detail,
            'kept' => $this->kept === null ? null : round($this->kept, 4),
            'complete' => $this->complete,
        ];
    }
}

<?php

namespace App\Grading\Meaning;

/**
 * Meaning mode's verdict on one unit or passage, stored with its attempt so
 * the results screen can explain the grade (§5.3).
 */
final readonly class MeaningResult
{
    /**
     * @param  list<ClauseResult>  $clauses
     */
    public function __construct(
        public MeaningOutcome $outcome,
        public float $threshold,
        public array $clauses = [],
        public ?string $model = null,
    ) {}

    /**
     * The lowest clause score, if any clause was scored.
     */
    public function score(): ?float
    {
        $scores = array_filter(array_map(fn (ClauseResult $clause) => $clause->score, $this->clauses), fn (?float $score) => $score !== null);

        return $scores === [] ? null : min($scores);
    }

    /**
     * Whether any clause dropped or added a negation.
     */
    public function changedNegation(): bool
    {
        foreach ($this->clauses as $clause) {
            if ($clause->status === ClauseStatus::Negation) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether any clause failed a check that didn't need the service.
     */
    public function failedGuard(): bool
    {
        foreach ($this->clauses as $clause) {
            if ($clause->status->isRejection() && $clause->status !== ClauseStatus::Failed) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'outcome' => $this->outcome->value,
            'threshold' => $this->threshold,
            'score' => $this->score() === null ? null : round($this->score(), 4),
            'model' => $this->model,
            'clauses' => array_map(fn (ClauseResult $clause) => $clause->toArray(), $this->clauses),
        ];
    }
}

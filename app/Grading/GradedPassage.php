<?php

namespace App\Grading;

/**
 * A whole-passage run: every unit is graded on its own, and the passage gets
 * its own grade from overall accuracy (§5.8).
 */
final readonly class GradedPassage
{
    /**
     * @param  list<GradedRecitation>  $units  In passage order.
     * @param  list<int>  $skippedUnits  Indexes into $units.
     * @param  list<int>  $outOfOrderUnits  Indexes into $units.
     */
    public function __construct(
        public GradedRecitation $passage,
        public array $units,
        public array $skippedUnits,
        public array $outOfOrderUnits,
    ) {}

    /**
     * The same result for a single unit whose question was read aloud first.
     */
    public function afterPrompt(string $spoken): self
    {
        if ($spoken === '') {
            return $this;
        }

        $prompt = WordDiff::prompt($spoken);

        return new self(
            $this->passage->startingWith($prompt),
            array_map(fn (GradedRecitation $unit, int $index) => $index === 0 ? $unit->startingWith($prompt) : $unit, $this->units, array_keys($this->units)),
            $this->skippedUnits,
            $this->outOfOrderUnits,
        );
    }
}

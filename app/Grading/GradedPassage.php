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
}

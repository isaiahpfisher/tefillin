<?php

namespace App\Grading\Meaning;

use App\Grading\GradedPassage;

/**
 * A graded run after Meaning mode: units that kept their meaning are graded
 * Good, and every unit has the verdict that explains its grade.
 */
final readonly class MeaningCheck
{
    /**
     * @param  list<MeaningResult>  $units  In passage order.
     */
    public function __construct(
        public GradedPassage $graded,
        public array $units,
        public MeaningResult $passage,
    ) {}
}

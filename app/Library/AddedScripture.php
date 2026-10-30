<?php

namespace App\Library;

use App\Models\Passage;
use App\Models\Unit;

/**
 * What an AddScripture call touched, and how much of it was new.
 */
final readonly class AddedScripture
{
    /**
     * @param  list<Unit>  $units
     * @param  list<Passage>  $passages
     */
    public function __construct(
        public array $units,
        public array $passages,
        public int $newUnits,
        public int $newPassages,
    ) {}
}

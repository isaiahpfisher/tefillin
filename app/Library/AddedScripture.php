<?php

namespace App\Library;

use App\Models\Unit;

/**
 * What adding scripture did, so the user can be told and taken there.
 */
final readonly class AddedScripture
{
    /**
     * @param  list<Unit>  $units  Every verse asked for, new or not.
     * @param  int  $newUnits  How many weren't in the library before.
     */
    public function __construct(
        public array $units,
        public int $newUnits,
    ) {}
}

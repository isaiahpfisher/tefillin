<?php

namespace App\Library;

use App\Models\Unit;
use RuntimeException;

/**
 * A unit's text couldn't be found. Never grade against empty text.
 */
class MissingUnitText extends RuntimeException
{
    public static function for(Unit $unit): self
    {
        return new self('No text found for '.($unit->promptText() ?? "unit {$unit->id}").'.');
    }
}

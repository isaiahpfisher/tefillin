<?php

namespace App\Library;

use RuntimeException;

class EsvLimitExceeded extends RuntimeException
{
    /**
     * @param  list<string>  $violations
     */
    public function __construct(public readonly array $violations)
    {
        parent::__construct(implode(' ', $violations));
    }
}

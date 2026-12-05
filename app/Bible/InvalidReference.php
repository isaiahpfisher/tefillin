<?php

namespace App\Bible;

use InvalidArgumentException;

class InvalidReference extends InvalidArgumentException
{
    public function __construct(
        public readonly string $segment,
        public readonly string $reason,
        /** Whether no book could be found, so the input may be a description instead (§4.4). */
        public readonly bool $noBook = false,
    ) {
        parent::__construct($segment === '' ? $reason : "“{$segment}”: {$reason}");
    }
}

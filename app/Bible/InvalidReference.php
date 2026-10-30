<?php

namespace App\Bible;

use InvalidArgumentException;

class InvalidReference extends InvalidArgumentException
{
    public function __construct(
        public readonly string $segment,
        public readonly string $reason,
    ) {
        parent::__construct($segment === '' ? $reason : "“{$segment}”: {$reason}");
    }
}

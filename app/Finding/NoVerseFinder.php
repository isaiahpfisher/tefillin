<?php

namespace App\Finding;

/**
 * For graders that only grade, such as Cohere. Typed references still work.
 */
class NoVerseFinder implements VerseFinder
{
    public function find(string $request): array
    {
        throw new FindingFailed('Finding verses needs Claude.');
    }
}

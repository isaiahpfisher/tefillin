<?php

namespace App\Finding;

/**
 * Suggests passages for a description, such as "verses about the armor of
 * God" (§4.4). It returns references only, never text: the text shown comes
 * from our own verses or the ESV API, and every reference is checked by the
 * reference parser before it's shown.
 *
 * @phpstan-type Found array{passages: list<array{reference: string, why: string}>, message: string}
 */
interface VerseFinder
{
    /**
     * @return Found Best first.
     *
     * @throws FindingFailed
     */
    public function find(string $request): array;
}

<?php

namespace App\Grading;

/**
 * One step of an alignment. Target only: missing. Spoken only: inserted.
 * Both: correct or substituted, depending on whether the keys match.
 */
final readonly class AlignedWord
{
    public function __construct(
        public ?int $target,
        public ?int $spoken,
    ) {}
}

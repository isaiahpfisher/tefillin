<?php

namespace App\Enums;

/**
 * Which recitation differences count as errors (§5.3). Meaning mode is
 * deferred (§14).
 */
enum Strictness: string
{
    /** Every word counts. */
    case Verbatim = 'verbatim';

    /** Function words may be dropped, swapped, or inserted; contractions match expansions. */
    case Standard = 'standard';

    public function isStricterThan(self $other): bool
    {
        return $this->rank() > $other->rank();
    }

    private function rank(): int
    {
        return match ($this) {
            self::Standard => 1,
            self::Verbatim => 2,
        };
    }
}

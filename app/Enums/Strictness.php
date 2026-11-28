<?php

namespace App\Enums;

/**
 * Which recitation differences count as errors (§5.3).
 */
enum Strictness: string
{
    /** Every word counts. */
    case Verbatim = 'verbatim';

    /** Function words may be dropped, swapped, or inserted; contractions match expansions. */
    case Standard = 'standard';

    /**
     * Graded as Standard first. A recitation that fails can still pass if
     * every clause keeps its meaning (§5.3).
     */
    case Meaning = 'meaning';

    public function isStricterThan(self $other): bool
    {
        return $this->rank() > $other->rank();
    }

    /**
     * Whether Standard's word-level forgiveness applies. Meaning mode's word
     * stage is exactly Standard.
     */
    public function isLenient(): bool
    {
        return $this !== self::Verbatim;
    }

    private function rank(): int
    {
        return match ($this) {
            self::Meaning => 0,
            self::Standard => 1,
            self::Verbatim => 2,
        };
    }
}

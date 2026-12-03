<?php

namespace App\Enums;

/**
 * What a recitation is compared on (§5.10): the exact words, or the meaning.
 */
enum GradingMode: string
{
    case Verbatim = 'verbatim';
    case Meaning = 'meaning';

    public function label(): string
    {
        return match ($this) {
            self::Verbatim => 'Word for word',
            self::Meaning => 'Meaning',
        };
    }
}

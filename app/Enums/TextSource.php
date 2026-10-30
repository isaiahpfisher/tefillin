<?php

namespace App\Enums;

/**
 * Where a translation's text comes from.
 */
enum TextSource: string
{
    /** Public-domain text seeded into the `verses` table. */
    case Local = 'local';

    /** Fetched from the ESV API on demand and never stored (§4.3). */
    case Esv = 'esv';
}

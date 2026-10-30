<?php

namespace App\Services\Esv;

interface EsvClient
{
    /**
     * Fetch a verse range within a single chapter.
     *
     * ESV text must never be persisted (§4.3); hold it in memory only.
     *
     * @return array<int, string> Verse number => verse text.
     *
     * @throws EsvRequestFailed
     */
    public function verses(string $book, int $chapter, int $from, int $to): array;
}

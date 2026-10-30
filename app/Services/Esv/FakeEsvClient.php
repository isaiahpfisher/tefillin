<?php

namespace App\Services\Esv;

/**
 * Stand-in for the ESV API when no key is configured. Returns predictable
 * placeholder text so ESV units can be practiced end to end in development.
 */
class FakeEsvClient implements EsvClient
{
    public function verses(string $book, int $chapter, int $from, int $to): array
    {
        $verses = [];

        foreach (range($from, $to) as $verse) {
            $verses[$verse] = "Placeholder text for {$book} chapter {$chapter} verse {$verse}.";
        }

        return $verses;
    }
}

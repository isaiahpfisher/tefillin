<?php

namespace App\Learning;

/**
 * Writes a short memory aid for each verse or card being learned.
 *
 * @phpstan-type Aid array{shape: string, picture: string, watch: list<array{words: string, tip: string}>}
 */
interface MemoryAidWriter
{
    /**
     * @param  non-empty-list<array{label: string, text: string}>  $items
     * @return non-empty-list<Aid> One aid per item, in the same order.
     *
     * @throws MemoryAidFailed
     */
    public function write(array $items): array;
}

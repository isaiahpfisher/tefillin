<?php

namespace App\Learning;

/**
 * For graders that only grade, such as Cohere. Learning works without aids.
 */
class NoMemoryAidWriter implements MemoryAidWriter
{
    public function write(array $items): array
    {
        throw new MemoryAidFailed('Memory aids need Claude.');
    }
}

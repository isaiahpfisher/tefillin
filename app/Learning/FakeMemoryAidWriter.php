<?php

namespace App\Learning;

use Closure;

/**
 * For tests and development without a Claude key. Queued results are used
 * first; otherwise each aid is built from the text itself.
 *
 * @phpstan-import-type Aid from MemoryAidWriter
 */
class FakeMemoryAidWriter implements MemoryAidWriter
{
    /** @var list<list<Aid>|MemoryAidFailed|Closure(list<array{label: string, text: string}>): list<Aid>> */
    private array $queue = [];

    /** @var list<list<array{label: string, text: string}>> */
    public array $calls = [];

    /**
     * @param  list<Aid>|MemoryAidFailed|Closure(list<array{label: string, text: string}>): list<Aid>  $result
     */
    public function push(array|MemoryAidFailed|Closure $result): static
    {
        $this->queue[] = $result;

        return $this;
    }

    public function write(array $items): array
    {
        $this->calls[] = $items;
        $next = array_shift($this->queue);

        if ($next instanceof MemoryAidFailed) {
            throw $next;
        }

        if ($next instanceof Closure) {
            $next = $next($items);
        }

        /** @var non-empty-list<Aid> */
        return $next ?? array_map(self::aid(...), $items);
    }

    /**
     * @param  array{label: string, text: string}  $item
     * @return Aid
     */
    private static function aid(array $item): array
    {
        $words = preg_split('/\s+/', trim($item['text'])) ?: [];
        $longest = collect($words)->map(fn (string $word) => trim($word, '.,;:!?“”"‘’\''))->sortByDesc(fn (string $word) => mb_strlen($word))->first() ?? '';

        return [
            'shape' => "{$item['label']} has ".count($words).' words. Learn it a phrase at a time.',
            'picture' => 'Picture the first words: “'.implode(' ', array_slice($words, 0, 3)).'”.',
            'watch' => $longest === '' ? [] : [['words' => $longest, 'tip' => 'The longest word. Say it slowly once.']],
        ];
    }
}

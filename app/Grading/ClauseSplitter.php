<?php

namespace App\Grading;

/**
 * Splits a target into the clauses Meaning mode judges (§5.3), at the
 * punctuation that ends a word. A clause shorter than MIN_WORDS joins its
 * neighbour, since a fragment that short says too little to judge.
 */
final class ClauseSplitter
{
    public const MIN_WORDS = 3;

    private const BOUNDARY = '/[,;:.?!\x{2014}][\'"\x{201D}\x{2019})\]]*$/u';

    /**
     * @param  list<Token>  $tokens
     * @return list<array{int, int}> Start (inclusive) and end (exclusive) token indexes.
     */
    public function spans(array $tokens): array
    {
        $spans = [];
        $start = 0;

        foreach ($tokens as $index => $token) {
            $next = $tokens[$index + 1] ?? null;

            // The silent half of an expanded contraction stays with its word.
            if ($next !== null && $next->display === '') {
                continue;
            }

            if ($next === null || preg_match(self::BOUNDARY, $token->display) === 1) {
                $spans[] = [$start, $index + 1];
                $start = $index + 1;
            }
        }

        return $this->mergeShort($spans, $tokens);
    }

    /**
     * @param  list<array{int, int}>  $spans
     * @param  list<Token>  $tokens
     * @return list<array{int, int}>
     */
    private function mergeShort(array $spans, array $tokens): array
    {
        $merged = [];

        foreach ($spans as $span) {
            $previous = array_pop($merged);

            if ($previous !== null && $this->words($previous, $tokens) < self::MIN_WORDS) {
                $merged[] = [$previous[0], $span[1]];
            } else {
                if ($previous !== null) {
                    $merged[] = $previous;
                }

                $merged[] = $span;
            }
        }

        // A short final clause joins the one before it.
        $final = array_pop($merged);

        if ($final === null) {
            return [];
        }

        $previous = array_pop($merged);

        if ($previous === null) {
            return [$final];
        }

        if ($this->words($final, $tokens) < self::MIN_WORDS) {
            return [...$merged, [$previous[0], $final[1]]];
        }

        return [...$merged, $previous, $final];
    }

    /**
     * @param  array{int, int}  $span
     * @param  list<Token>  $tokens
     */
    private function words(array $span, array $tokens): int
    {
        return count(array_filter(array_slice($tokens, $span[0], $span[1] - $span[0]), fn (Token $t) => $t->display !== ''));
    }
}

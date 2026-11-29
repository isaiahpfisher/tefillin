<?php

namespace App\Progress;

use App\Models\Attempt;

/**
 * Words missed or swapped repeatedly across attempts (§8.2), such as always
 * saying "eternal" for "everlasting".
 *
 * A word counts once per recitation. A passage's verses are separate attempts
 * from one recitation, and the same word can be in several of them.
 *
 * An attempt with no correct words says nothing about any one word: it was
 * skipped or abandoned, so it's left out.
 */
class TroubleWords
{
    private const MINIMUM_ATTEMPTS = 2;

    private const MOST_SHOWN = 8;

    /**
     * @param  iterable<Attempt>  $attempts
     * @return list<array{word: string, attempts: int, said: string|null}>
     */
    public function from(iterable $attempts): array
    {
        $words = [];

        foreach ($attempts as $attempt) {
            if (! $this->hasCorrectWord($attempt)) {
                continue;
            }

            foreach ($this->missesIn($attempt) as $key => $miss) {
                $words[$key]['word'] ??= $miss['word'];
                $words[$key]['recitations'][$attempt->parent_attempt_id ?? $attempt->id] = true;

                if ($miss['said'] !== null) {
                    $words[$key]['said'][$miss['said']] = ($words[$key]['said'][$miss['said']] ?? 0) + 1;
                }
            }
        }

        $trouble = [];

        foreach ($words as $word) {
            $attempts = count($word['recitations']);

            if ($attempts >= self::MINIMUM_ATTEMPTS) {
                $trouble[] = [
                    'word' => $word['word'],
                    'attempts' => $attempts,
                    'said' => $this->mostCommon($word['said'] ?? []),
                ];
            }
        }

        usort($trouble, fn (array $a, array $b) => [$b['attempts'], $a['word']] <=> [$a['attempts'], $b['word']]);

        return array_slice($trouble, 0, self::MOST_SHOWN);
    }

    private function hasCorrectWord(Attempt $attempt): bool
    {
        foreach ($attempt->word_diffs as $diff) {
            if ($diff['status'] === 'correct') {
                return true;
            }
        }

        return false;
    }

    /**
     * Each word once per attempt, however many times it appears in the text.
     *
     * @return array<string, array{word: string, said: string|null}>
     */
    private function missesIn(Attempt $attempt): array
    {
        $misses = [];

        foreach ($attempt->word_diffs as $diff) {
            $target = $diff['target'] ?? null;

            if (! is_string($target) || $target === '' || $diff['counts'] !== true) {
                continue;
            }

            if (! in_array($diff['status'], ['missing', 'substituted', 'hinted'], true)) {
                continue;
            }

            $word = trim($target, " \t\n.,;:!?\"'()[]—–-“”‘’");
            $spoken = $diff['status'] === 'substituted' ? ($diff['spoken'] ?? null) : null;

            $misses[mb_strtolower($word)] ??= ['word' => $word, 'said' => is_string($spoken) ? $spoken : null];
        }

        return $misses;
    }

    /**
     * @param  array<string, int>  $said
     */
    private function mostCommon(array $said): ?string
    {
        if ($said === []) {
            return null;
        }

        arsort($said);

        return (string) array_key_first($said);
    }
}

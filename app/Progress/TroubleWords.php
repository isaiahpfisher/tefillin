<?php

namespace App\Progress;

use App\Models\Attempt;

/**
 * Words and phrases missed or changed again and again (§8.2), such as saying
 * "eternal" for "everlasting" every time. Only differences that counted are
 * considered, not forgiven ones like old and modern English.
 */
class TroubleWords
{
    /** A word must go wrong in at least this many recitations. */
    private const MINIMUM_ATTEMPTS = 2;

    private const MOST_SHOWN = 8;

    /** Longer stretches, such as a whole missed clause, are a different kind of trouble. */
    private const MOST_WORDS = 4;

    /**
     * @param  iterable<Attempt>  $attempts
     * @return list<array{word: string, attempts: int, said: string|null}>
     */
    public function from(iterable $attempts): array
    {
        $words = [];

        foreach ($attempts as $attempt) {
            foreach ($attempt->notes ?? [] as $note) {
                $reference = trim($note['reference'], " \t\n.,;:!?\"'()[]—–-“”‘’");

                if (! $note['counts'] || $reference === '' || ! in_array($note['kind'], ['missed', 'changed'], true)
                    || str_word_count($reference) > self::MOST_WORDS) {
                    continue;
                }

                $key = mb_strtolower($reference);
                $words[$key]['word'] ??= $reference;
                $words[$key]['recitations'][$attempt->id] = true;

                if ($note['said'] !== '') {
                    $words[$key]['said'][$note['said']] = ($words[$key]['said'][$note['said']] ?? 0) + 1;
                }
            }
        }

        $trouble = [];

        foreach ($words as $word) {
            $count = count($word['recitations']);

            if ($count >= self::MINIMUM_ATTEMPTS) {
                $said = $word['said'] ?? [];
                arsort($said);

                $trouble[] = ['word' => $word['word'], 'attempts' => $count, 'said' => $said === [] ? null : (string) array_key_first($said)];
            }
        }

        usort($trouble, fn (array $a, array $b) => [$b['attempts'], $a['word']] <=> [$a['attempts'], $b['word']]);

        return array_slice($trouble, 0, self::MOST_SHOWN);
    }
}

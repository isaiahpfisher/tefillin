<?php

namespace App\Grading;

use App\Enums\Strictness;

/**
 * Finds the cheapest word-by-word alignment of a transcript to its target.
 *
 * Substituting costs more than a single miss or insertion but less than both,
 * and swapping whole verses costs more than moving one, which lets the passage
 * grader spot units recited out of order. Ties prefer the insertion, placing
 * repeated words after their first occurrence so restarts are easy to detect.
 *
 * Saying a word again soon after its place in the target is cheap, so a restart
 * reads as repeated words rather than substitutions for text not yet reached.
 *
 * Back-pointers are one string per row: a full chapter is millions of cells.
 */
final class Aligner
{
    public const FUNCTION_WORDS = ['a', 'an', 'the', 'and', 'but', 'or', 'so', 'of', 'that'];

    private const MISS = 10;

    private const INSERT = 10;

    private const SUBSTITUTE = 15;

    private const FUNCTION_WORD = 1;

    private const REPEAT = 3;

    /** How many target words back a repeated word can be. */
    private const REPEAT_WINDOW = 40;

    public static function isFunctionWord(Token $token): bool
    {
        return in_array($token->word, self::FUNCTION_WORDS, true);
    }

    /**
     * @param  list<Token>  $target
     * @param  list<Token>  $spoken
     * @return list<AlignedWord>
     */
    public function align(array $target, array $spoken, Strictness $strictness): array
    {
        $lenient = $strictness === Strictness::Standard;
        $free = array_map(fn (Token $t) => $lenient && self::isFunctionWord($t), $target);
        $freeSpoken = array_map(fn (Token $t) => $lenient && self::isFunctionWord($t), $spoken);

        $n = count($target);
        $m = count($spoken);

        $previous = [0];

        for ($j = 1; $j <= $m; $j++) {
            $previous[$j] = $previous[$j - 1] + ($freeSpoken[$j - 1] ? self::FUNCTION_WORD : self::INSERT);
        }

        $back = [str_repeat('I', $m + 1)];
        $spokenKeys = array_column($spoken, 'key');
        $lastSeen = [];

        for ($i = 1; $i <= $n; $i++) {
            $missCost = $free[$i - 1] ? self::FUNCTION_WORD : self::MISS;
            $key = $target[$i - 1]->key;
            $lastSeen[$key] = $i;
            $current = [$previous[0] + $missCost];
            $row = str_repeat('I', $m + 1);
            $row[0] = 'D';

            for ($j = 1; $j <= $m; $j++) {
                $spokenKey = $spokenKeys[$j - 1];

                $best = $current[$j - 1] + match (true) {
                    $freeSpoken[$j - 1] => self::FUNCTION_WORD,
                    isset($lastSeen[$spokenKey]) && $i - $lastSeen[$spokenKey] < self::REPEAT_WINDOW => self::REPEAT,
                    default => self::INSERT,
                };

                $diagonal = $previous[$j - 1] + match (true) {
                    $key === $spokenKey => 0,
                    $free[$i - 1] && $freeSpoken[$j - 1] => self::FUNCTION_WORD,
                    default => self::SUBSTITUTE,
                };

                if ($diagonal < $best) {
                    $best = $diagonal;
                    $row[$j] = 'M';
                }

                $miss = $previous[$j] + $missCost;

                if ($miss < $best) {
                    $best = $miss;
                    $row[$j] = 'D';
                }

                $current[$j] = $best;
            }

            $back[$i] = $row;
            $previous = $current;
        }

        $words = [];
        $i = $n;
        $j = $m;

        while ($i > 0 || $j > 0) {
            $step = $back[$i][$j];

            if ($step === 'M') {
                $words[] = new AlignedWord(--$i, --$j);
            } elseif ($step === 'D') {
                $words[] = new AlignedWord(--$i, null);
            } else {
                $words[] = new AlignedWord(null, --$j);
            }
        }

        return array_reverse($words);
    }
}

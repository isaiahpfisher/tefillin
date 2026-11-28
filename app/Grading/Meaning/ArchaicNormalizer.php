<?php

namespace App\Grading\Meaning;

use App\Enums\Strictness;
use App\Grading\Normalizer;

/**
 * Modernizes archaic English before Meaning mode compares texts (§5.3):
 * "Thou knowest my heart" and "you know my heart" should read alike, and "I
 * shall not want" should mean lack, not desire. The word and phrase lists live
 * in resources/data/archaic.php.
 *
 * Lowercasing, punctuation, numbers and contractions are handled by the
 * grading Normalizer, so both texts are tokenized exactly as they're graded.
 */
final class ArchaicNormalizer
{
    /** "-est" only marks a verb within this many words after "thou". */
    private const THOU_REACH = 4;

    /** @var array{words: array<string, string>, phrases: array<string, string>, eth: list<string>, est: list<string>}|null */
    private static ?array $data = null;

    public function __construct(private Normalizer $normalizer = new Normalizer) {}

    public function normalize(string $text): string
    {
        $words = array_column($this->normalizer->tokens($text, Strictness::Meaning), 'word');

        return implode(' ', $this->modernize($words));
    }

    /**
     * @param  list<string>  $words  Lowercase, without punctuation.
     * @return list<string>
     */
    public function modernize(array $words): array
    {
        $data = self::data();
        $lastThou = null;
        $modern = [];

        foreach ($words as $index => $word) {
            // "thou art the highest" is a superlative, not a verb.
            $afterThou = $lastThou !== null && $index - $lastThou <= self::THOU_REACH
                && ! in_array($words[$index - 1] ?? null, ['the', 'most'], true);

            if ($word === 'thou') {
                $lastThou = $index;
            }

            $modern[] = match (true) {
                isset($data['words'][$word]) => $data['words'][$word],
                $this->isEth($word, $data['eth']) => $this->thirdPerson(substr($word, 0, -3)),
                $afterThou && $this->isEst($word, $data['est']) => $this->secondPerson(substr($word, 0, -3)),
                default => $word,
            };
        }

        return $this->phrases(array_values(array_filter($modern, fn (string $word) => $word !== '')), $data['phrases']);
    }

    /**
     * Replace each phrase in $words, longest phrases first.
     *
     * @param  list<string>  $words
     * @param  array<string, string>  $phrases
     * @return list<string>
     */
    private function phrases(array $words, array $phrases): array
    {
        uksort($phrases, fn (string $a, string $b) => substr_count($b, ' ') <=> substr_count($a, ' '));

        foreach ($phrases as $phrase => $replacement) {
            $match = explode(' ', $phrase);
            $length = count($match);

            for ($i = 0; $i + $length <= count($words); $i++) {
                if (array_slice($words, $i, $length) === $match) {
                    $with = explode(' ', $replacement);
                    array_splice($words, $i, $length, $with);
                    $i += count($with) - 1;
                }
            }
        }

        return $words;
    }

    /**
     * @param  list<string>  $exceptions
     */
    private function isEth(string $word, array $exceptions): bool
    {
        return strlen($word) > 4
            && str_ends_with($word, 'eth')
            && ! str_ends_with($word, 'tieth') // "twentieth"
            && ! in_array($word, $exceptions, true);
    }

    /**
     * @param  list<string>  $exceptions
     */
    private function isEst(string $word, array $exceptions): bool
    {
        return strlen($word) > 4 && str_ends_with($word, 'est') && ! in_array($word, $exceptions, true);
    }

    /**
     * The stem of a "-eth" verb as "he ___": giv → gives, lead → leads, cri → cries, sitt → sits.
     */
    private function thirdPerson(string $stem): string
    {
        return match (true) {
            $this->isDoubled($stem) => substr($stem, 0, -1).'s',
            str_ends_with($stem, 'i') => substr($stem, 0, -1).'ies',
            (bool) preg_match('/(?:s|sh|ch|x|z|o)$/', $stem) => $stem.'es',
            $this->droppedE($stem) => $stem.'es',
            default => $stem.'s',
        };
    }

    /**
     * The stem of a "-est" verb as "you ___": know → know, giv → give, se → see, sitt → sit.
     */
    private function secondPerson(string $stem): string
    {
        return match (true) {
            $this->isDoubled($stem) => substr($stem, 0, -1),
            $this->droppedE($stem), $stem === 'se' => $stem.'e',
            default => $stem,
        };
    }

    /**
     * "sitt(eth)", "begett(eth)": the ending doubled a consonant. Double l and s
     * are part of the word: "dwell", "pass".
     */
    private function isDoubled(string $stem): bool
    {
        return preg_match('/([bdgmnprt])\1$/', $stem) === 1;
    }

    /**
     * Whether the base verb ended in a silent "e" that the ending replaced:
     * "giv(e)", "lov(e)", "mak(e)", "com(e)".
     */
    private function droppedE(string $stem): bool
    {
        return str_ends_with($stem, 'v')
            || (bool) preg_match('/^[^aeiou]*[aeiou][bcdfgklmnprstz]$/', $stem);
    }

    /**
     * @return array{words: array<string, string>, phrases: array<string, string>, eth: list<string>, est: list<string>}
     */
    private static function data(): array
    {
        // Not resource_path(): this also runs in plain unit tests and the calibration command.
        return self::$data ??= require dirname(__DIR__, 3).'/resources/data/archaic.php';
    }
}

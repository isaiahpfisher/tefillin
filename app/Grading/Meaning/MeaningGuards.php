<?php

namespace App\Grading\Meaning;

use App\Grading\Token;

/**
 * Checks that don't trust the meaning model (§5.3). Embeddings score "God so
 * loved the world" and "God never loved the world" almost alike, and even an
 * entailment model can miss a swapped name, so a dropped or added negation, a
 * missing name, or too few of the clause's words fail the clause before it's
 * scored.
 *
 * Words are compared after archaic modernization, names by their grading key
 * so that homophones and spelling variants still match.
 */
final class MeaningGuards
{
    public const NEGATIONS = ['not', 'no', 'never', 'nor', 'neither', 'none', 'nothing', 'nobody', 'nowhere'];

    /** Words that carry too little meaning to count towards overlap. */
    private const FILLER = [
        'a', 'an', 'the', 'and', 'but', 'or', 'so', 'of', 'that', 'to', 'for', 'in', 'on', 'at', 'by', 'with', 'from', 'as',
        'is', 'are', 'was', 'were', 'be', 'been', 'it', 'this', 'which', 'who', 'then', 'there', 'he', 'she', 'they', 'we',
        'you', 'i', 'him', 'her', 'them', 'us', 'me', 'his', 'their', 'our', 'your', 'my', 'shall', 'will', 'has', 'have', 'had',
    ];

    /** Capitalized for reverence or grammar, not names. */
    private const NOT_NAMES = [
        'i', 'o', 'oh', 'he', 'him', 'his', 'himself', 'she', 'her', 'thou', 'thee', 'thy', 'thine', 'you', 'your', 'yours',
        'me', 'my', 'mine', 'we', 'us', 'our', 'who', 'whom', 'whose', 'which', 'they', 'them', 'their',
    ];

    /**
     * The negation word dropped or added, if the two disagree. A negation in
     * the target must be said somewhere in $spokenNearby, and one said must be
     * written somewhere in $targetNearby, since rewording can move a "not"
     * into the next clause.
     *
     * All modernized words. Without the nearby words, only the clause itself
     * is compared.
     *
     * @param  list<string>  $target
     * @param  list<string>  $spokenNearby  What was said for this clause and around it.
     * @param  list<string>|null  $spoken  What was said for this clause.
     * @param  list<string>|null  $targetNearby  The target around this clause, including it.
     */
    public function negation(array $target, array $spokenNearby, ?array $spoken = null, ?array $targetNearby = null): ?string
    {
        $dropped = array_values(array_intersect($target, self::NEGATIONS));
        $added = array_values(array_intersect($spoken ?? $spokenNearby, self::NEGATIONS));

        return match (true) {
            $dropped !== [] && array_intersect($spokenNearby, self::NEGATIONS) === [] => $dropped[0],
            $added !== [] && array_intersect($targetNearby ?? $target, self::NEGATIONS) === [] => $added[0],
            default => null,
        };
    }

    /**
     * The first name in the clause that wasn't said. A name is a capitalized
     * word in the middle of a sentence: a capital after punctuation may just
     * start a sentence or quotation ("Verily", "Except").
     *
     * @param  list<Token>  $target  The clause's tokens.
     * @param  list<bool>  $afterBreak  For each target token, whether punctuation precedes it.
     * @param  list<Token>  $spoken
     * @param  list<list<string>>  $alternatives  For each target token, other names that mean the same (SameNames).
     */
    public function missingName(array $target, array $afterBreak, array $spoken, array $alternatives = []): ?string
    {
        $said = [];
        $saidWords = array_map(SameNames::word(...), $spoken);

        foreach ($spoken as $token) {
            $said[$token->key] = true;

            // "God's" was said as the name.
            if (preg_match('/[\'\x{2019}]s\W*$/u', $token->display) === 1) {
                $said[substr($token->key, 0, -1)] = true;
            }
        }

        foreach ($target as $index => $token) {
            if ($afterBreak[$index] || ! $this->isCapitalized($token) || in_array($token->word, self::NOT_NAMES, true)) {
                continue;
            }

            if (! isset($said[$token->key]) && array_intersect($alternatives[$index] ?? [], $saidWords) === []) {
                return (string) preg_replace('/[^\p{L}\p{N}\'-]/u', '', $token->display);
            }
        }

        return null;
    }

    /**
     * The share (%) of the clause's meaningful words that were said.
     *
     * @param  list<string>  $target  Modernized words.
     * @param  list<string>  $spoken  Modernized words.
     */
    public function overlap(array $target, array $spoken): float
    {
        $words = array_unique(array_diff($target, self::FILLER));

        if ($words === []) {
            return 100.0;
        }

        return count(array_intersect($words, $spoken)) / count($words) * 100;
    }

    private function isCapitalized(Token $token): bool
    {
        return ! $token->isNumber && preg_match('/^\P{L}*\p{Lu}/u', $token->display) === 1;
    }
}

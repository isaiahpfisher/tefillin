<?php

namespace App\Grading\Meaning;

/**
 * Scores how close two texts are in meaning: the local meaning service in
 * meaning-service/ (§5.3).
 */
interface SimilarityScorer
{
    /**
     * @param  list<array{reference: string, attempt: string}>  $pairs
     *
     * @throws SimilarityFailed
     */
    public function scores(array $pairs): Similarities;
}

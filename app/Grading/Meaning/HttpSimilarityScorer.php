<?php

namespace App\Grading\Meaning;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * The meaning service in meaning-service/, on localhost.
 */
class HttpSimilarityScorer implements SimilarityScorer
{
    public function __construct(
        private string $baseUrl,
        private int $timeout,
    ) {}

    public function scores(array $pairs): Similarities
    {
        if ($pairs === []) {
            return new Similarities([], '');
        }

        try {
            $response = Http::timeout($this->timeout)
                ->acceptJson()
                ->post(rtrim($this->baseUrl, '/').'/similarity/batch', ['pairs' => $pairs]);
        } catch (ConnectionException $e) {
            throw new SimilarityFailed('The meaning service is unreachable: '.$e->getMessage(), previous: $e);
        }

        if ($response->failed()) {
            throw new SimilarityFailed("The meaning service returned HTTP {$response->status()}.");
        }

        $scores = $response->json('scores');
        $model = $response->json('model');

        if (! is_array($scores) || ! array_is_list($scores) || count($scores) !== count($pairs)) {
            throw new SimilarityFailed('The meaning service returned the wrong number of scores.');
        }

        foreach ($scores as $score) {
            if (! is_int($score) && ! is_float($score)) {
                throw new SimilarityFailed('The meaning service returned a malformed score.');
            }
        }

        return new Similarities(
            array_map(fn (int|float $score) => min(1.0, max(0.0, (float) $score)), $scores),
            is_string($model) ? $model : '',
        );
    }
}

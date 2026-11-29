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

    /** Under the service's limit, and few enough to score before the timeout. */
    private const PAIRS_PER_REQUEST = 50;

    public function scores(array $pairs): Similarities
    {
        $scores = [];
        $covered = [];
        $model = '';

        foreach (array_chunk($pairs, self::PAIRS_PER_REQUEST) as $chunk) {
            $batch = $this->batch($chunk);
            array_push($scores, ...$batch->scores);
            $covered = $covered === null || $batch->covered === null ? null : [...$covered, ...$batch->covered];
            $model = $batch->model;
        }

        return new Similarities($scores, $model, $covered);
    }

    /**
     * @param  non-empty-list<array{reference: string, attempt: string}>  $pairs
     *
     * @throws SimilarityFailed
     */
    private function batch(array $pairs): Similarities
    {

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

        $model = $response->json('model');
        // Missing from the embedding method, and from a service that hasn't
        // been restarted since this was added.
        $covered = $response->json('covered');

        return new Similarities(
            $this->numbers($response->json('scores'), count($pairs)),
            is_string($model) ? $model : '',
            $covered === null ? null : $this->numbers($covered, count($pairs)),
        );
    }

    /**
     * @return list<float> Each from 0 to 1.
     *
     * @throws SimilarityFailed
     */
    private function numbers(mixed $values, int $count): array
    {
        if (! is_array($values) || ! array_is_list($values) || count($values) !== $count) {
            throw new SimilarityFailed('The meaning service returned the wrong number of scores.');
        }

        return array_map(fn (mixed $value) => is_int($value) || is_float($value)
            ? min(1.0, max(0.0, (float) $value))
            : throw new SimilarityFailed('The meaning service returned a malformed score.'), $values);
    }
}

<?php

namespace App\Grading\Meaning;

/**
 * Stand-in for the meaning service in development and tests. Every pair
 * gets the same score unless one is set for its reference text.
 */
class FakeSimilarityScorer implements SimilarityScorer
{
    /** @var array<string, float> */
    private array $byReference = [];

    /** @var array<string, float> */
    private array $coveredByReference = [];

    private ?float $covered = 1.0;

    private ?SimilarityFailed $failure = null;

    /** @var list<list<array{reference: string, attempt: string}>> */
    private array $calls = [];

    public function __construct(private float $default = 1.0) {}

    /**
     * @param  string|null  $forReference  The normalized reference text.
     */
    public function willReturn(float $score, ?string $forReference = null): static
    {
        if ($forReference === null) {
            $this->default = $score;
        } else {
            $this->byReference[$forReference] = $score;
        }

        return $this;
    }

    /**
     * How much of the reference each attempt says. Null acts like a service
     * that can't tell.
     *
     * @param  string|null  $forReference  The normalized reference text.
     */
    public function willCover(?float $covered, ?string $forReference = null): static
    {
        if ($forReference === null || $covered === null) {
            $this->covered = $covered;
        } else {
            $this->coveredByReference[$forReference] = $covered;
        }

        return $this;
    }

    public function willFail(string $message = 'Fake meaning service failure.'): static
    {
        $this->failure = new SimilarityFailed($message);

        return $this;
    }

    public function scores(array $pairs): Similarities
    {
        $this->calls[] = $pairs;

        if ($this->failure !== null) {
            throw $this->failure;
        }

        return new Similarities(
            array_map(fn (array $pair) => $this->byReference[$pair['reference']] ?? $this->default, $pairs),
            'fake',
            $this->covered === null
                ? null
                : array_map(fn (array $pair) => $this->coveredByReference[$pair['reference']] ?? $this->covered, $pairs),
        );
    }

    /**
     * @return list<list<array{reference: string, attempt: string}>>
     */
    public function calls(): array
    {
        return $this->calls;
    }
}

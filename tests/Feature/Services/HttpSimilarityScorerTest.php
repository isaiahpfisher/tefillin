<?php

use App\Grading\Meaning\FakeSimilarityScorer;
use App\Grading\Meaning\HttpSimilarityScorer;
use App\Grading\Meaning\SimilarityFailed;
use App\Grading\Meaning\SimilarityScorer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function scorer(): HttpSimilarityScorer
{
    return new HttpSimilarityScorer('http://127.0.0.1:8765/', 5);
}

$pairs = [
    ['reference' => 'for god so loved the world', 'attempt' => 'god loved the world so much'],
    ['reference' => 'the lord is my shepherd', 'attempt' => 'the lord looks after me'],
];

test('every pair is scored in one request, in order', function () use ($pairs) {
    Http::fake(['127.0.0.1:8765/similarity/batch' => Http::response(['scores' => [0.93, 0.71], 'model' => 'all-MiniLM-L6-v2'])]);

    $result = scorer()->scores($pairs);

    expect($result->scores)->toBe([0.93, 0.71])
        ->and($result->model)->toBe('all-MiniLM-L6-v2');

    Http::assertSent(fn (Request $request) => $request->url() === 'http://127.0.0.1:8765/similarity/batch' && $request['pairs'] === $pairs);
});

test('coverage is returned when the service gives it', function (mixed $covered, ?array $expected) use ($pairs) {
    Http::fake(['*' => Http::response(['scores' => [0.9, 0.8], 'covered' => $covered, 'model' => 'm'])]);

    expect(scorer()->scores($pairs)->covered)->toBe($expected);
})->with([
    'entailment' => [[0.7, 1.2], [0.7, 1.0]],
    'embedding' => [null, null],
]);

test('a service from before coverage still works', function () use ($pairs) {
    Http::fake(['*' => Http::response(['scores' => [0.9, 0.8], 'model' => 'm'])]);

    expect(scorer()->scores($pairs)->covered)->toBeNull();
});

test('long recitations are scored in several requests, in order', function () {
    Http::fake(['*' => fn (Request $request) => Http::response([
        'scores' => $scores = array_map(fn (array $pair) => (int) $pair['reference'] / 1000, $request['pairs']),
        'covered' => $scores,
        'model' => 'm',
    ])]);

    $result = scorer()->scores(array_map(fn (int $n) => ['reference' => (string) $n, 'attempt' => 'x'], range(1, 120)));

    expect($result->scores)->toBe(array_map(fn (int $n) => $n / 1000, range(1, 120)))
        ->and($result->covered)->toBe($result->scores);
    Http::assertSentCount(3);
});

test('scores are clamped to 0–1', function () use ($pairs) {
    Http::fake(['*' => Http::response(['scores' => [-0.2, 1], 'model' => 'm'])]);

    expect(scorer()->scores($pairs)->scores)->toBe([0.0, 1.0]);
});

test('no pairs means no request', function () {
    Http::fake();

    expect(scorer()->scores([])->scores)->toBe([]);

    Http::assertNothingSent();
});

test('a failing service throws', function (Closure $response) use ($pairs) {
    Http::fake(['*' => $response]);

    scorer()->scores($pairs);
})->with([
    'unreachable' => fn () => fn () => throw new ConnectionException('Connection refused'),
    'server error' => fn () => Http::response('boom', 500),
    'wrong count' => fn () => Http::response(['scores' => [0.9], 'model' => 'm']),
    'malformed coverage' => fn () => Http::response(['scores' => [0.9, 0.8], 'covered' => [0.9], 'model' => 'm']),
    'malformed' => fn () => Http::response(['scores' => ['high', 'low'], 'model' => 'm']),
])->throws(SimilarityFailed::class);

test('the configured driver is resolved', function (string $driver, string $class) {
    config(['services.meaning.driver' => $driver]);
    app()->forgetInstance(SimilarityScorer::class);

    expect(app(SimilarityScorer::class))->toBeInstanceOf($class);
})->with([
    ['http', HttpSimilarityScorer::class],
    ['fake', FakeSimilarityScorer::class],
]);

test('the fake cannot be used in production', function () {
    config(['services.meaning.driver' => 'fake']);
    app()->forgetInstance(SimilarityScorer::class);
    app()->detectEnvironment(fn () => 'production');

    app(SimilarityScorer::class);
})->throws(RuntimeException::class, 'cannot be used in production');

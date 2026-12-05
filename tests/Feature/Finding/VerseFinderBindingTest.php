<?php

use App\Finding\ClaudeVerseFinder;
use App\Finding\FakeVerseFinder;
use App\Finding\NoVerseFinder;
use App\Finding\PassageSearch;
use App\Finding\VerseFinder;

test('the finder follows the Claude driver', function (string $driver, string $class, bool $available) {
    config(['services.claude.driver' => $driver, 'services.claude.key' => 'sk-ant-test', 'services.cohere.key' => 'co-test']);

    expect(app(VerseFinder::class))->toBeInstanceOf($class)
        ->and(app(PassageSearch::class)->available())->toBe($available);
})->with([
    'claude' => ['claude', ClaudeVerseFinder::class, true],
    'cohere' => ['cohere', NoVerseFinder::class, false],
    'fake' => ['fake', FakeVerseFinder::class, true],
]);

test('the fake finder is shared so tests can queue results', function () {
    config(['services.claude.driver' => 'fake']);

    expect(app(VerseFinder::class))->toBe(app(VerseFinder::class));
});

test('the fake finder refuses to resolve in production', function () {
    config(['services.claude.driver' => 'fake']);
    app()->detectEnvironment(fn () => 'production');

    app(VerseFinder::class);
})->throws(RuntimeException::class, 'cannot be used in production');

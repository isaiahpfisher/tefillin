<?php

use App\Services\Esv\EsvRequestFailed;
use App\Services\Esv\HttpEsvClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function esv(): HttpEsvClient
{
    return new HttpEsvClient('test-key', 'https://esv.test/v3', 5);
}

test('it fetches a range and splits it into verses', function () {
    Http::fake([
        'esv.test/*' => Http::response([
            'canonical' => 'Romans 8:28–29',
            'passages' => ["  [28] And we know that for those who love God all things work together for good,\n for those who are called according to his purpose.\n\n  [29] For those whom he foreknew he also predestined. "],
        ]),
    ]);

    $verses = esv()->verses('Romans', 8, 28, 29);

    expect($verses)->toBe([
        28 => 'And we know that for those who love God all things work together for good, for those who are called according to his purpose.',
        29 => 'For those whom he foreknew he also predestined.',
    ]);

    Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://esv.test/v3/passage/text/')
        && $request->hasHeader('Authorization', 'Token test-key')
        && $request['q'] === 'Romans 8:28-29'
        && $request['include-headings'] === 'false'
        && $request['include-footnotes'] === 'false');
});

test('it ignores verse numbers outside the requested range', function () {
    Http::fake(['*' => Http::response(['passages' => ['[1] In the beginning. [2] The earth. [3] Light.']])]);

    expect(esv()->verses('Genesis', 1, 2, 2))->toBe([2 => 'The earth.']);
});

test('it throws when the API returns an error', function () {
    Http::fake(['*' => Http::response(['detail' => 'Invalid token.'], 401)]);

    esv()->verses('John', 3, 16, 16);
})->throws(EsvRequestFailed::class, 'HTTP 401');

test('it throws when the API cannot be reached', function () {
    Http::fake(fn () => throw new ConnectionException('timeout'));

    esv()->verses('John', 3, 16, 16);
})->throws(EsvRequestFailed::class, 'Could not reach');

test('it throws when the API returns no passage', function () {
    Http::fake(['*' => Http::response(['passages' => []])]);

    esv()->verses('John', 99, 1, 1);
})->throws(EsvRequestFailed::class, 'no text');

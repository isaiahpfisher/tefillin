<?php

use App\Finding\ClaudeVerseFinder;
use App\Finding\FindingFailed;

test('suggestions are read from Claude’s JSON', function () {
    $found = ClaudeVerseFinder::parse(json_encode([
        'passages' => [
            ['reference' => ' Ephesians 6:10–18 ', 'why' => 'The whole armor of God.'],
            ['reference' => '', 'why' => 'An empty reference is skipped.'],
            ['why' => 'So is a missing one.'],
        ],
        'message' => '',
    ]));

    expect($found)->toBe([
        'passages' => [['reference' => 'Ephesians 6:10–18', 'why' => 'The whole armor of God.']],
        'message' => '',
    ]);
});

test('no passages keeps the message', function () {
    expect(ClaudeVerseFinder::parse('{"passages": [], "message": "Try a topic."}'))
        ->toBe(['passages' => [], 'message' => 'Try a topic.']);
});

test('unreadable JSON fails', function (string $json) {
    expect(fn () => ClaudeVerseFinder::parse($json))->toThrow(FindingFailed::class);
})->with(['not json' => ['nope'], 'no passages' => ['{"message": ""}'], 'empty' => ['']]);

test('only the request is sent, escaped', function () {
    expect(ClaudeVerseFinder::input('<b>love</b> & joy'))->toBe('<request>&lt;b&gt;love&lt;/b&gt; &amp; joy</request>');
});

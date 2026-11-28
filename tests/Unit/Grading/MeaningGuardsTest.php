<?php

use App\Enums\Strictness;
use App\Grading\Meaning\MeaningGuards;
use App\Grading\Normalizer;

function guardWords(string $text): array
{
    return array_column((new Normalizer)->tokens($text, Strictness::Meaning), 'word');
}

function missingName(string $target, string $spoken): ?string
{
    $normalizer = new Normalizer;
    $tokens = $normalizer->tokens($target, Strictness::Meaning);
    $afterBreak = [];
    $previous = null;

    foreach ($tokens as $token) {
        $afterBreak[] = $previous === null || preg_match('/[,;:.?!]$/', $previous) === 1;
        $previous = $token->display !== '' ? $token->display : $previous;
    }

    return (new MeaningGuards)->missingName($tokens, $afterBreak, $normalizer->tokens($spoken, Strictness::Meaning));
}

test('a dropped negation is caught', function () {
    expect((new MeaningGuards)->negation(guardWords('should not perish'), guardWords('should perish')))->toBe('not');
});

test('an added negation is caught', function () {
    expect((new MeaningGuards)->negation(guardWords('I shall want'), guardWords('I shall never want')))->toBe('never');
});

test('a negation said another way passes', function () {
    expect((new MeaningGuards)->negation(guardWords('I shall not want'), guardWords("I won't want")))->toBeNull()
        ->and((new MeaningGuards)->negation(guardWords('fear no evil'), guardWords('fear no evil')))->toBeNull();
});

test('a swapped name is caught', function () {
    expect(missingName('and Jesus said unto Peter, Follow me', 'and Jesus said to Paul follow me'))->toBe('Peter');
});

test('a dropped name is caught', function () {
    expect(missingName('For God so loved the world', 'for he so loved the world'))->toBe('God');
});

test('names are matched by sound and spelling, not case', function () {
    expect(missingName('the elders of Israel', 'the elders of israel'))->toBeNull()
        ->and(missingName('my Saviour', 'my savior'))->toBeNull();
});

test('a capital that starts a sentence or quotation is not a name', function () {
    expect(missingName('Jesus answered, Verily I say', 'jesus answered truly i say'))->toBeNull();
});

test('pronouns capitalized for reverence are not names', function () {
    expect(missingName('and Him only shalt thou serve', 'and only him you shall serve'))->toBeNull();
});

test('overlap is the share of meaningful words said', function () {
    $guards = new MeaningGuards;

    expect($guards->overlap(guardWords('for god so loved the world'), guardWords('god loved the world so much')))->toBe(100.0)
        ->and($guards->overlap(guardWords('the lord is my shepherd'), guardWords('the sky is blue')))->toBe(0.0)
        ->and($guards->overlap(guardWords('the lord is my shepherd'), guardWords('my lord')))->toBe(50.0);
});

test('a negation said in the next clause still counts', function () {
    $guards = new MeaningGuards;
    // "neither be dismayed", said as part of "do not be afraid or dismayed".
    $target = guardWords('neither be thou dismayed');
    $nearby = guardWords('do not be afraid or dismayed');

    expect($guards->negation($target, $nearby, guardWords('or dismayed'), guardWords('be not afraid neither be thou dismayed')))->toBeNull()
        ->and($guards->negation($target, guardWords('be afraid and be dismayed'), guardWords('be dismayed'), $target))->toBe('neither');
});

test('a possessive name counts as the name', function () {
    expect(missingName('the gift of God', "god's gift"))->toBeNull();
});

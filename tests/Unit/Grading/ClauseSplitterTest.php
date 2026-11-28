<?php

use App\Enums\Strictness;
use App\Grading\ClauseSplitter;
use App\Grading\Normalizer;

function clauses(string $text): array
{
    $tokens = (new Normalizer)->tokens($text, Strictness::Meaning);

    return array_map(
        fn (array $span) => implode(' ', array_filter(array_column(array_slice($tokens, $span[0], $span[1] - $span[0]), 'display'))),
        (new ClauseSplitter)->spans($tokens),
    );
}

test('text is split at clause punctuation', function () {
    expect(clauses('For God so loved the world, that he gave his only begotten Son; that whosoever believeth in him should not perish.'))
        ->toBe(['For God so loved the world,', 'that he gave his only begotten Son;', 'that whosoever believeth in him should not perish.']);
});

test('text without punctuation is one clause', function () {
    expect(clauses('for god so loved the world'))->toBe(['for god so loved the world']);
});

test('short fragments join the clause after them', function () {
    expect(clauses('Verily, verily, I say unto thee, Except a man be born again'))
        ->toBe(['Verily, verily, I say unto thee,', 'Except a man be born again']);
});

test('a short final clause joins the one before it', function () {
    expect(clauses('Jesus said unto them, I am.'))->toBe(['Jesus said unto them, I am.']);
});

test('punctuation inside closing quotes still ends a clause', function () {
    expect(clauses('And God said, “Let there be light,” and there was light.'))
        ->toBe(['And God said,', '“Let there be light,”', 'and there was light.']);
});

test('an expanded contraction stays in one clause', function () {
    $tokens = (new Normalizer)->tokens("We don't know, but they will see it.", Strictness::Meaning);

    expect(clauses("We don't know, but they will see it."))->toBe(["We don't know,", 'but they will see it.']);

    $spans = (new ClauseSplitter)->spans($tokens);

    // We, do, (not), know | but, they, will, see, it
    expect($spans)->toBe([[0, 4], [4, 9]]);
});

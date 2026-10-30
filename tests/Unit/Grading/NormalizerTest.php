<?php

use App\Enums\Strictness;
use App\Grading\Normalizer;
use App\Grading\Token;

/**
 * @return list<string>
 */
function keys(string $text, Strictness $strictness = Strictness::Verbatim): array
{
    return array_map(fn (Token $t) => $t->key, (new Normalizer)->tokens($text, $strictness));
}

test('capitalization and punctuation are ignored', function (string $a, string $b) {
    expect(keys($a))->toBe(keys($b));
})->with([
    ['For God so loved the world,', 'for god so loved the world'],
    ['Jesus wept.', 'JESUS WEPT!'],
    ['“Fear not”: he said—', 'fear not he said'],
    ['the LORD’s house', "the lord's house"],
    ['the Lord’s house', 'the lords house'],
    ['the sons’ wives', 'the sons wives'],
    ['burnt-offering', 'burnt offering'],
]);

test('number forms match', function (string $a, string $b) {
    expect(keys($a))->toBe(keys($b));
})->with([
    ['twenty', '20'],
    ['twenty-one', '21'],
    ['twenty one', '21'],
    ['one hundred and forty four', '144'],
    ['an hundred and forty and four thousand', '144,000'],
    ['a thousand', '1000'],
    ['one thousand', '1,000'],
    ['four and twenty', '24'],
    ['seven hundred', '700'],
    ['two hundred fifty', '250'],
    ['third', '3rd'],
    ['twelfth', '12th'],
]);

test('a number phrase is one token that keeps its original words for display', function () {
    $tokens = (new Normalizer)->tokens('an hundred and forty years', Strictness::Verbatim);

    expect($tokens)->toHaveCount(2)
        ->and($tokens[0]->display)->toBe('an hundred and forty')
        ->and($tokens[0]->isNumber)->toBeTrue()
        ->and($tokens[1]->word)->toBe('years');
});

test('words around numbers are not swallowed', function (string $text, int $count) {
    expect(keys($text))->toHaveCount($count);
})->with([
    'unit and unit stay separate' => ['two and three', 3],
    'adjacent numbers stay separate' => ['three sixteen', 2],
    'a alone is a word' => ['a man', 2],
    'trailing and is a word' => ['forty and they', 3],
]);

test('different numbers do not match', function () {
    expect(keys('forty'))->not->toBe(keys('fourteen'))
        ->and(keys('144'))->not->toBe(keys('145'));
});

test('homophones match', function (string $a, string $b) {
    expect(keys($a))->toBe(keys($b));
})->with([
    ['Son', 'sun'],
    ['their', 'there'],
    ['Abel', 'able'],
    ['Cain', 'cane'],
    ['Mary', 'merry'],
    ['Saviour', 'Savior'],
    ['two', 'to'],
    ['2', 'too'],
    ['four', 'for'],
    ['4', 'fore'],
]);

test('words that merely look alike do not match', function (string $a, string $b) {
    expect(keys($a))->not->toBe(keys($b));
})->with([
    ['eternal', 'everlasting'],
    ['in', 'unto'],
    ['the', 'thee'],
    ['him', 'them'],
]);

test('contractions match their expansions only in Standard', function (string $contraction, string $expansion) {
    expect(keys($contraction, Strictness::Standard))->toBe(keys($expansion, Strictness::Standard))
        ->and(keys($contraction, Strictness::Verbatim))->not->toBe(keys($expansion, Strictness::Verbatim));
})->with([
    ["don't", 'do not'],
    ['don’t', 'do not'],
    ["I'm", 'I am'],
    ["won't", 'will not'],
    ['cannot', 'can not'],
    ["let's", 'let us'],
]);

test('an expanded contraction displays once', function () {
    $tokens = (new Normalizer)->tokens("don't", Strictness::Standard);

    expect(array_column($tokens, 'display'))->toBe(["don't", ''])
        ->and(array_column($tokens, 'word'))->toBe(['do', 'not']);
});

test('empty and punctuation-only text has no tokens', function (string $text) {
    expect(keys($text))->toBe([]);
})->with(['', '   ', '— … !']);

test('every homophone word appears in exactly one group, in lowercase with no apostrophes', function () {
    $groups = require __DIR__.'/../../../resources/data/homophones.php';
    $words = array_merge(...$groups);

    expect(array_diff_assoc($words, array_unique($words)))->toBe([])
        ->and(array_filter($words, fn (string $w) => $w !== strtolower($w) || str_contains($w, "'")))->toBe([]);
});

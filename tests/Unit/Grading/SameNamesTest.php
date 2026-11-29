<?php

use App\Bible\Book;
use App\Enums\Strictness;
use App\Grading\Meaning\SameNames;
use App\Grading\Normalizer;

/**
 * What's accepted for the first $name in the text, besides itself.
 *
 * @return list<string>
 */
function otherNames(string $text, string $name, ?Book $book = null): array
{
    $tokens = (new Normalizer)->tokens($text, Strictness::Meaning);
    $index = array_search($name, array_map(SameNames::word(...), $tokens), true);

    return array_values(array_diff((new SameNames($tokens, $book))->acceptedFor((int) $index), [$name]));
}

test('God can be said for the LORD where it is God\'s name', function (string $text, ?Book $book) {
    expect(otherNames($text, 'lord', $book))->toContain('god', 'yahweh');
})->with([
    'in capitals' => ['The LORD is my shepherd', null],
    'a possessive' => ['the LORD’s house', null],
    'in the New Testament' => ['The LORD said unto my Lord', Book::Acts],
    'Lord GOD' => ['Thus saith the Lord GOD', Book::Ezekiel],
    'without capitals, in the Old Testament' => ['the law of the Lord, and on his law', Book::Psalms],
]);

test('nothing else can be said for Lord where it may not be God', function (string $text, ?Book $book) {
    expect(otherNames($text, 'lord', $book))->toBe([]);
})->with([
    'the Lord\'s brother' => ['James the Lord’s brother', Book::Galatians],
    'the Lord Jesus' => ['God our Father and the Lord Jesus Christ', Book::Galatians],
    'unknown book' => ['Rejoice in the Lord', null],
    'a master' => ['nor the servant above his lord', Book::Matthew],
    'a master, in the Old Testament' => ['and his lord saw it', Book::Genesis],
]);

test('my Lord is not God beside the LORD', function () {
    $tokens = (new Normalizer)->tokens('The LORD said unto my Lord', Strictness::Meaning);
    $names = new SameNames($tokens, Book::Psalms);

    expect($names->acceptedFor(1))->toContain('god')
        ->and($names->acceptedFor(5))->toBe([]);
});

test('the Lord can be said for God unless it could be someone else', function (string $text, ?Book $book, bool $accepted) {
    expect(in_array('lord', otherNames($text, 'god', $book), true))->toBe($accepted);
})->with([
    ['God is our refuge', Book::Psalms, true],
    ['For God so loved the world', Book::John, true],
    ['What is God', null, true],
    ['Grace to you from God our Father and the Lord Jesus Christ', Book::Galatians, false],
    ['The gift of God is through Jesus', Book::Romans, false],
]);

test('Jesus and Christ are the same, but the Christ is a title', function () {
    expect(otherNames('through Christ which strengtheneth me', 'christ'))->toBe(['jesus'])
        ->and(otherNames('And Jesus wept', 'jesus'))->toBe(['christ'])
        ->and(otherNames('Thou art the Christ', 'christ'))->toContain('messiah')->not->toContain('jesus')
        ->and(otherNames('We have found the Messias', 'messias'))->toContain('messiah', 'christ');
});

test('the Holy Ghost is the Holy Spirit, but other spirits are not', function () {
    expect(otherNames('which is the Holy Ghost', 'ghost'))->toBe(['spirit'])
        ->and(otherNames('the Holy Spirit', 'spirit'))->toBe(['ghost'])
        ->and(otherNames('the Spirit of God', 'spirit'))->toBe([])
        ->and(otherNames('he gave up the Ghost', 'ghost'))->toBe([]);
});

test('older spellings match newer ones, but only for names', function () {
    $rewrite = fn (string $text, string $said) => implode(' ', (new SameNames((new Normalizer)->tokens($text, Strictness::Meaning)))->rewrite(explode(' ', $said)));

    expect(otherNames('to visit Cephas', 'cephas'))->toBe(['peter'])
        ->and(otherNames('the prophet Esaias', 'esaias'))->toBe(['isaiah'])
        ->and(otherNames('Saul of Tarsus', 'saul'))->toBe([])
        ->and($rewrite('to visit Cephas', 'visit cephas'))->toBe('visit peter')
        ->and($rewrite('Marcus, my son', 'marcus and mark'))->toBe('mark and mark')
        // Not a name here, so it's left alone.
        ->and($rewrite('a mark in the hand', 'a marcus'))->toBe('a marcus');
});

test('the LORD your God is the same as God', function () {
    $rewrite = fn (string $text, string $said) => implode(' ', (new SameNames((new Normalizer)->tokens($text, Strictness::Meaning)))->rewrite(explode(' ', $said)));

    expect($rewrite('for the LORD thy God is with thee', 'for the lord your god is with you'))->toBe('for god is with you')
        ->and($rewrite('My Lord and my God', 'my lord and my god'))->toBe('my lord and my god')
        ->and($rewrite('serve the Lord our God', 'the lord our god'))->toBe('the lord our god');
});

test('every name is in only one group, in lowercase', function () {
    $names = array_merge(...require dirname(__DIR__, 3).'/resources/data/names.php');

    expect($names)->toBe(array_unique($names))
        ->and($names)->toBe(array_map(strtolower(...), $names));
});

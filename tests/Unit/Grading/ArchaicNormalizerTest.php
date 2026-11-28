<?php

use App\Grading\Meaning\ArchaicNormalizer;

function modern(string $text): string
{
    return (new ArchaicNormalizer)->normalize($text);
}

test('text is lowercased and stripped of punctuation', function () {
    expect(modern('Jesus wept.'))->toBe('jesus wept');
});

test('real KJV verses are modernized', function (string $kjv, string $modern) {
    expect(modern($kjv))->toBe($modern);
})->with([
    'John 3:16' => [
        'For God so loved the world, that he gave his only begotten Son, that whosoever believeth in him should not perish, but have everlasting life.',
        'for god so loved the world that he gave his only begotten son that whoever believes in him should not perish but have everlasting life',
    ],
    'Psalm 23:2-3' => [
        'He maketh me to lie down in green pastures: he leadeth me beside the still waters. He restoreth my soul.',
        'he makes me to lie down in green pastures he leads me beside the still waters he restores my soul',
    ],
    'Psalm 23:4' => [
        'Yea, though I walk through the valley of the shadow of death, I will fear no evil: for thou art with me; thy rod and thy staff they comfort me.',
        'yes though i walk through the valley of the shadow of death i will fear no evil for you are with me your rod and your staff they comfort me',
    ],
    'Matthew 6:9' => [
        'Our Father which art in heaven, Hallowed be thy name.',
        'our father which are in heaven hallowed be your name',
    ],
    'Proverbs 3:5' => [
        'Trust in the LORD with all thine heart; and lean not unto thine own understanding.',
        'trust in the lord with all your heart and lean not to your own understanding',
    ],
    'Psalm 139:2' => [
        'Thou knowest my downsitting and mine uprising, thou understandest my thought afar off.',
        'you know my downsitting and mine uprising you understand my thought afar off',
    ],
    'John 14:6' => [
        'Jesus saith unto him, I am the way, the truth, and the life.',
        'jesus says to him i am the way the truth and the life',
    ],
]);

test('-eth endings follow the spelling of the modern verb', function (string $archaic, string $modern) {
    expect(modern($archaic))->toBe($modern);
})->with([
    ['he giveth', 'he gives'],
    ['he loveth', 'he loves'],
    ['he walketh', 'he walks'],
    ['he crieth', 'he cries'],
    ['he passeth', 'he passes'],
    ['he sitteth', 'he sits'],
    ['he dwelleth', 'he dwells'],
    ['he heareth', 'he hears'],
]);

test('-est endings are modernized after thou', function (string $archaic, string $modern) {
    expect(modern($archaic))->toBe($modern);
})->with([
    ['thou knowest', 'you know'],
    ['thou givest', 'you give'],
    ['thou lovest me', 'you love me'],
    ['thou seest', 'you see'],
    ['thou that sittest', 'you that sit'],
]);

test('words that only look archaic are left alone', function (string $text, string $modern) {
    expect(modern($text))->toBe($modern);
})->with([
    'a superlative' => ['the greatest of these', 'the greatest of these'],
    'a superlative after thou' => ['thou art the highest', 'you are the highest'],
    'a noun ending in -est' => ['thou art my rest', 'you are my rest'],
    'a name ending in -eth' => ['in Nazareth', 'in nazareth'],
    'a plural ending in -eth' => ['his teeth', 'his teeth'],
    'an ordinal' => ['the twentieth day', 'the twentieth day'],
]);

test('contractions are expanded so a negation is a word of its own', function () {
    expect(modern("We don't know"))->toBe('we do not know');
});

test('phrases with an archaic sense are modernized', function (string $text, string $modern) {
    expect(modern($text))->toBe($modern);
})->with([
    'Psalm 23:1' => ['The LORD is my shepherd; I shall not want.', 'the lord is my shepherd i shall not lack'],
    'after a modernized word' => ['thou shalt not want', 'you shall not lack'],
    'after an -eth ending' => ['he wanteth nothing for his soul', 'he lacks nothing for his soul'],
    'the longest phrase wins' => ['they shall not be in want', 'they shall not lack'],
    'every occurrence' => ['i shall not want and you shall not want', 'i shall not lack and you shall not lack'],
]);

test('modern uses of a phrase word are left alone', function () {
    expect(modern('I want to know him'))->toBe('i want to know him');
});

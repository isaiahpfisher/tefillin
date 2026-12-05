<?php

use App\Bible\Book;
use App\Bible\InvalidReference;
use App\Bible\Reference;
use App\Bible\ReferenceParser;
use App\Bible\VerseRange;

/**
 * Parse a single reference and summarize its ranges as "chapter:from-to".
 *
 * @return list<string>
 */
function ranges(string $input): array
{
    $references = ReferenceParser::parse($input);

    expect($references)->toHaveCount(1);

    return array_map(
        fn (VerseRange $r) => "{$r->chapter}:{$r->from}-{$r->to}",
        $references[0]->ranges,
    );
}

test('a single verse is one single-verse range', function () {
    $reference = ReferenceParser::parse('John 3:16')[0];

    expect($reference->book)->toBe(Book::John)
        ->and(ranges('John 3:16'))->toBe(['3:16-16'])
        ->and($reference->isSingleVerse())->toBeTrue();
});

test('a verse range within a chapter is one range', function () {
    expect(ranges('Rom 8:28-39'))->toBe(['8:28-39'])
        ->and(ReferenceParser::parse('Rom 8:28-39')[0]->isSingleVerse())->toBeFalse();
});

test('a whole chapter covers every verse in it', function () {
    expect(ranges('Ps 23'))->toBe(['23:1-6'])
        ->and(ranges('Psalm 119'))->toBe(['119:1-176']);
});

test('a whole book is one range per chapter', function () {
    $ranges = ranges('Ruth');

    expect($ranges)->toBe(['1:1-22', '2:1-23', '3:1-18', '4:1-22']);
});

test('a range crossing chapters is split per chapter', function () {
    expect(ranges('Rom 7:24–8:2'))->toBe(['7:24-25', '8:1-2'])
        ->and(ranges('Gen 1:30-3:2'))->toBe(['1:30-31', '2:1-25', '3:1-2']);
});

test('a chapter range is whole chapters', function () {
    expect(ranges('Ps 1-3'))->toBe(['1:1-6', '2:1-12', '3:1-8']);
});

test('single-chapter books treat bare numbers as verses', function () {
    expect(ranges('Jude 3'))->toBe(['1:3-3'])
        ->and(ranges('Jude 24-25'))->toBe(['1:24-25'])
        ->and(ranges('Jude 1:3'))->toBe(['1:3-3'])
        ->and(ranges('Jude'))->toBe(['1:1-25']);
});

test('multiple references are separated by semicolons', function () {
    $references = ReferenceParser::parse('Rom 8:28–39; Ps 23; John 1:1–14;');

    expect(array_map(fn (Reference $r) => $r->book, $references))
        ->toBe([Book::Romans, Book::Psalms, Book::John]);
});

test('commas add verses or chapters', function (string $input, array $expected) {
    expect(ranges($input))->toBe($expected);
})->with([
    'verses' => ['John 3:16,18', ['3:16-16', '3:18-18']],
    'verses and ranges' => ['Rom 8:1-2, 28, 38-39', ['8:1-2', '8:28-28', '8:38-39']],
    'chapters' => ['Ps 23, 24', ['23:1-6', '24:1-10']],
    'a new chapter' => ['Rom 8:28, 12:1-2, 9', ['8:28-28', '12:1-2', '12:9-9']],
    'after a range across chapters' => ['Rom 7:24-8:2, 5', ['7:24-25', '8:1-2', '8:5-5']],
    'single-chapter books' => ['Jude 3, 24-25', ['1:3-3', '1:24-25']],
]);

test('a reference without a book uses the one before it', function () {
    $references = ReferenceParser::parse('Rom 8:28; 12:1-2; Ps 23');

    expect(array_map(fn (Reference $r) => $r->ranges[0]->label(), $references))
        ->toBe(['Romans 8:28', 'Romans 12:1–2', 'Psalm 23']);
});

test('a comma can come before another book', function () {
    $references = ReferenceParser::parse('John 3:16, 1 John 4:8-9, Ps 23');

    expect(array_map(fn (Reference $r) => $r->ranges[0]->label(), $references))
        ->toBe(['John 3:16', '1 John 4:8–9', 'Psalm 23']);
});

test('dash styles, spacing, and dotted verse separators are tolerated', function (string $input) {
    expect(ranges($input))->toBe(['8:28-39']);
})->with(['Rom 8:28-39', 'Rom 8:28–39', 'Rom 8:28—39', 'Rom 8:28 - 39', 'Rom 8.28-39', 'rom. 8:28-39', 'Romans8:28-39']);

test('numbered books parse correctly', function () {
    $reference = ReferenceParser::parse('1 Cor 13:4-7')[0];

    expect($reference->book)->toBe(Book::FirstCorinthians)
        ->and(ranges('1 Cor 13:4-7'))->toBe(['13:4-7'])
        ->and(ReferenceParser::parse('II Tim 3:16')[0]->book)->toBe(Book::SecondTimothy);
});

test('ranges have readable labels', function (string $input, string $label) {
    expect(ReferenceParser::parse($input)[0]->ranges[0]->label())->toBe($label);
})->with([
    ['Rom 8:28-39', 'Romans 8:28–39'],
    ['Ps 23', 'Psalm 23'],
    ['John 3:16', 'John 3:16'],
    ['Jude 3', 'Jude 3'],
    ['Jude', 'Jude'],
]);

test('invalid references give clear errors', function (string $input, string $message) {
    expect(fn () => ReferenceParser::parse($input))->toThrow(InvalidReference::class, $message);
})->with([
    'empty' => ['', 'Enter at least one reference.'],
    'only separators' => [' ; ; ', 'Enter at least one reference.'],
    'unknown book' => ['Hezekiah 3:1', '“Hezekiah 3:1”: Unknown book “Hezekiah”.'],
    'no book' => ['3:16', '“3:16”: Start with a book name, like “Romans 8:28”.'],
    'chapter too high' => ['Rom 17', '“Rom 17”: Romans has 16 chapters.'],
    'verse too high' => ['Rom 8:40', '“Rom 8:40”: Romans 8 has 39 verses.'],
    'verse zero' => ['Rom 8:0', '“Rom 8:0”: Romans 8 has 39 verses.'],
    'backwards' => ['Rom 8:39-28', '“Rom 8:39-28”: The range ends before it starts.'],
    'backwards across chapters' => ['Rom 8:1-7:2', '“Rom 8:1-7:2”: The range ends before it starts.'],
    'single-chapter verse too high' => ['Jude 30', '“Jude 30”: Jude has 25 verses.'],
    'comma verse too high' => ['John 3:16,99', '“John 3:16,99”: John 3 has 36 verses.'],
    'empty comma part' => ['John 3:16,,18', '“John 3:16,,18”: Couldn’t read the chapter and verse numbers.'],
    'garbage numbers' => ['Rom 8:28:3', '“Rom 8:28:3”: Couldn’t read the chapter and verse numbers.'],
]);

test('an error says when no book was found, so the input can be searched instead', function (string $input, bool $noBook) {
    try {
        ReferenceParser::parse($input);
    } catch (InvalidReference $e) {
        expect($e->noBook)->toBe($noBook);

        return;
    }

    $this->fail("“{$input}” parsed.");
})->with([
    'a description' => ['armor of God', true],
    'a misspelled book' => ['Romns 8', true],
    'numbers alone' => ['3:16', true],
    'a later segment' => ['Ps 23; verses about fear', true],
    'chapter too high' => ['Romans 99', false],
    'verse too high' => ['Rom 8:40', false],
    'empty' => ['', false],
]);

test('error messages name the bad segment among several', function () {
    expect(fn () => ReferenceParser::parse('Ps 23; Rom 99; John 3:16'))
        ->toThrow(InvalidReference::class, '“Rom 99”: Romans has 16 chapters.');
});

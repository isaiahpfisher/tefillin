<?php

use App\Bible\Book;
use App\Enums\Forgiveness;
use App\Enums\Grade;
use App\Enums\Strictness;
use App\Enums\WordStatus;
use App\Grading\Aligner;
use App\Grading\GradedRecitation;
use App\Grading\GradingSettings;
use App\Grading\Normalizer;
use App\Grading\RecitationGrader;
use App\Grading\RecitationRules;
use App\Grading\WordDiff;

function grader(): RecitationGrader
{
    $normalizer = new Normalizer;

    return new RecitationGrader($normalizer, new Aligner, new RecitationRules($normalizer));
}

function grade(string $target, string $transcript, Strictness $strictness = Strictness::Verbatim, array $hinted = [], ?Book $book = null, int $threshold = 95): GradedRecitation
{
    return grader()->gradeUnit($target, $transcript, new GradingSettings($strictness, $threshold), $hinted, $book);
}

const JOHN = 'For God so loved the world';

test('a perfect recitation is Good, never Easy', function () {
    $result = grade('For God so loved the world, that he gave his only begotten Son', 'for god so loved the world that he gave his only begotten sun');

    expect($result->errors)->toBe(0)
        ->and($result->accuracy)->toBe(100.0)
        ->and($result->grade)->toBe(Grade::Good);
});

test('saying nothing scores zero and marks every word missing', function () {
    $result = grade(JOHN, '', Strictness::Standard);

    expect($result->accuracy)->toBe(0.0)
        ->and($result->errors)->toBe(6)
        ->and($result->grade)->toBe(Grade::Again);
});

test('differences are classified word by word', function () {
    $result = grade('have everlasting life in him', 'have eternal life him now');

    $statuses = array_map(fn (WordDiff $d) => $d->status, $result->diffs);

    expect($statuses)->toBe([WordStatus::Correct, WordStatus::Substituted, WordStatus::Correct, WordStatus::Missing, WordStatus::Correct, WordStatus::Inserted])
        ->and($result->errors)->toBe(3);
});

test('unsaid text at the end counts as missing', function () {
    expect(grade(JOHN, 'for god so')->withStatus(WordStatus::Missing))->toHaveCount(3);
});

// §5.4, row by row.
test('restarts are forgiven at every strictness', function (Strictness $strictness, string $target, string $said) {
    $result = grade($target, $said, $strictness);

    expect($result->errors)->toBe(0)
        ->and($result->withStatus(WordStatus::Inserted)[0]->forgiveness)->toBe(Forgiveness::Restart);
})->with([Strictness::Verbatim, Strictness::Standard])->with([
    'from the beginning' => [JOHN, 'for god so loved the for god so loved the world'],
    'backing up a little' => ['one two three four five', 'one two three four two three four five'],
    'a stutter' => [JOHN, 'for god god so loved the world'],
]);

test('a restart followed by stopping early is repeats and missing words, not substitutions', function (Strictness $strictness) {
    $result = grade(JOHN, 'for god for god so', $strictness);

    expect($result->withStatus(WordStatus::Substituted))->toBe([])
        ->and(array_column($result->withStatus(WordStatus::Inserted), 'forgiveness'))->toBe([Forgiveness::Restart, Forgiveness::Restart]);
})->with([Strictness::Verbatim, Strictness::Standard]);

test('repeating an earlier word in place of the right one is still one error', function () {
    expect(grade('he loved them', 'he he them')->errors)->toBe(1);
});

test('a wrong word then corrected is an error only in Verbatim', function (Strictness $strictness, int $errors) {
    $result = grade('and have everlasting life', 'and have eternal everlasting life', $strictness);

    expect($result->errors)->toBe($errors)
        ->and($result->withStatus(WordStatus::Inserted)[0]->forgiveness)->toBe(Forgiveness::SelfCorrection);
})->with([[Strictness::Verbatim, 1], [Strictness::Standard, 0]]);

test('a restart that abandons a mistake counts only the mistake, only in Verbatim', function (Strictness $strictness, int $errors) {
    expect(grade(JOHN, 'for god so laved the for god so loved the world', $strictness)->errors)->toBe($errors);
})->with([[Strictness::Verbatim, 1], [Strictness::Standard, 0]]);

test('insertions are errors per word', function (Strictness $strictness) {
    expect(grade(JOHN, 'for god so very much loved the world', $strictness)->errors)->toBe(2);
})->with([Strictness::Verbatim, Strictness::Standard]);

// §5.3.
test('Standard forgives function words dropped, swapped, or inserted', function (string $said) {
    expect(grade('the world and a son of man', $said, Strictness::Standard)->errors)->toBe(0)
        ->and(grade('the world and a son of man', $said, Strictness::Verbatim)->errors)->toBeGreaterThan(0);
})->with([
    'dropped' => ['world and a son of man'],
    'swapped' => ['the world and the son of man'],
    'inserted' => ['the world and a son of the man'],
]);

test('Standard still counts prepositions and pronouns', function (string $target, string $said) {
    expect(grade($target, $said, Strictness::Standard)->errors)->toBe(1);
})->with([
    ['believe in him', 'believe to him'],
    ['he loved them', 'she loved them'],
]);

test('a function word swapped for a non-function word still counts in Standard', function () {
    expect(grade('the world', 'our world', Strictness::Standard)->errors)->toBe(1);
});

test('contractions match their expansions only in Standard', function () {
    expect(grade('I do not know', "I don't know", Strictness::Standard)->errors)->toBe(0)
        ->and(grade('I do not know', "I don't know", Strictness::Verbatim)->errors)->toBeGreaterThan(0);
});

// §5.5.
test('hinted words count as missed even if then said', function () {
    $result = grade(JOHN, 'for god so loved the world', hinted: [3]);

    expect($result->errors)->toBe(1)
        ->and($result->withStatus(WordStatus::Hinted)[0]->target)->toBe('loved');
});

// §6.2.
test('a spoken reference is ignored', function (string $said) {
    $result = grade(JOHN, $said, book: Book::John);

    expect($result->errors)->toBe(0)
        ->and($result->withStatus(WordStatus::Inserted)[0]->forgiveness)->toBe(Forgiveness::Reference);
})->with([
    'John 3:16 for god so loved the world',
    'john chapter three verse sixteen for god so loved the world',
    'for god so loved the world john three sixteen',
]);

test('reference words are not forgiven without a book to match, or mid-recitation', function () {
    expect(grade(JOHN, 'john 3:16 for god so loved the world')->errors)->toBeGreaterThan(0)
        ->and(grade(JOHN, 'for god so john three loved the world', book: Book::John)->errors)->toBeGreaterThan(0);
});

// §5.6–5.7, with the spec's example at T = 95.
test('a pass is Good from 98%, and Hard with any slip below that', function (int $correct, int $total, int $threshold, Grade $grade) {
    expect(Grade::for($correct, $total, $threshold))->toBe($grade);
})->with([
    'below threshold' => [94, 100, 95, Grade::Again],
    'at a threshold over 90' => [95, 100, 95, Grade::Hard],
    'one mistake in a verse' => [29, 30, 95, Grade::Hard],
    'perfect' => [100, 100, 95, Grade::Good],
    'at a lower threshold' => [80, 100, 80, Grade::Hard],
    'just under 98' => [979, 1000, 80, Grade::Hard],
    'exactly 98' => [49, 50, 80, Grade::Good],
    'exactly the threshold, at 90' => [90, 100, 90, Grade::Hard],
    'just under a threshold of 90' => [899, 1000, 90, Grade::Again],
    'a threshold of 100' => [99, 100, 100, Grade::Again],
]);

test('short units get no special handling: one error can fail them', function () {
    expect(grade('Jesus wept', 'Jesus cried')->grade)->toBe(Grade::Again);
});

test('accuracy never goes below zero', function () {
    $result = grade('Jesus wept', 'one two three four five six seven eight nine');

    expect($result->accuracy)->toBe(0.0)
        ->and($result->errors)->toBeGreaterThan(2);
});

test('empty target text is rejected', function () {
    grade('— …', 'anything');
})->throws(InvalidArgumentException::class);

// §5.8.
const FIRST = 'the lord is my shepherd i shall not want';
const SECOND = 'he maketh me to lie down in green pastures';
const THIRD = 'he restoreth my soul he leadeth me in the paths of righteousness';

function passage(string $said, Strictness $strictness = Strictness::Verbatim, array $hinted = [])
{
    return grader()->gradePassage([FIRST, SECOND, THIRD], $said, new GradingSettings($strictness, 95), $hinted);
}

test('a clean passage run grades every unit and the passage', function () {
    $result = passage(FIRST.' '.SECOND.' '.THIRD);

    expect($result->passage->grade)->toBe(Grade::Good)
        ->and(array_map(fn ($u) => $u->grade, $result->units))->toBe([Grade::Good, Grade::Good, Grade::Good])
        ->and($result->skippedUnits)->toBe([])
        ->and($result->outOfOrderUnits)->toBe([]);
});

test('errors count against the unit they fall in and the passage', function () {
    $result = passage(FIRST.' he maketh me to lie down in lush pastures '.THIRD);

    expect(array_map(fn ($u) => $u->errors, $result->units))->toBe([0, 1, 0])
        ->and($result->passage->errors)->toBe(1);
});

test('a skipped unit counts all its words as missed, even function words in Standard', function () {
    $result = passage(SECOND.' '.THIRD, Strictness::Standard);

    expect($result->skippedUnits)->toBe([0])
        ->and($result->units[0]->errors)->toBe(9)
        ->and($result->units[0]->grade)->toBe(Grade::Again)
        ->and($result->units[1]->grade)->toBe(Grade::Good)
        ->and($result->passage->errors)->toBe(9);
});

test('a unit out of order counts against the passage only', function () {
    $result = passage(FIRST.' '.THIRD.' '.SECOND);

    expect($result->outOfOrderUnits)->toBe([1])
        ->and($result->skippedUnits)->toBe([])
        ->and(array_map(fn ($u) => $u->grade, $result->units))->toBe([Grade::Good, Grade::Good, Grade::Good])
        ->and($result->passage->errors)->toBe(9)
        ->and($result->passage->grade)->toBe(Grade::Again);
});

test('an out-of-order unit keeps its own errors', function () {
    $result = passage(FIRST.' '.THIRD.' he maketh me to lie down in lush pastures');

    expect($result->outOfOrderUnits)->toBe([1])
        ->and($result->units[1]->errors)->toBe(1)
        ->and($result->passage->errors)->toBe(10);
});

test('a badly garbled unit is not mistaken for one recited out of order', function () {
    $result = passage(FIRST.' '.THIRD.' completely different words were said here instead today');

    expect($result->outOfOrderUnits)->toBe([]);
});

test('hint indexes run across the whole passage', function () {
    $result = passage(FIRST.' '.SECOND.' '.THIRD, hinted: [9]);

    expect($result->units[1]->withStatus(WordStatus::Hinted)[0]->target)->toBe('he')
        ->and($result->units[0]->errors)->toBe(0)
        ->and($result->passage->errors)->toBe(1);
});

test('a long passage grades in reasonable time', function () {
    $verse = 'blessed are the pure in heart for they shall see god and inherit the earth';
    $text = implode(' ', array_fill(0, 120, $verse));

    $start = microtime(true);
    $result = grade($text, $text);

    expect($result->errors)->toBe(0)
        ->and(microtime(true) - $start)->toBeLessThan(5.0);
});

test('saying "can\'t" for "can" is an error, not a self-correction', function (Strictness $strictness) {
    expect(grade('we can serve God', 'we can\'t serve God', $strictness)->errors)->toBe(1)
        ->and(grade('we cannot serve God', 'we can serve God', $strictness)->errors)->toBe(1);
})->with([Strictness::Standard, Strictness::Meaning, Strictness::Verbatim]);

test('a whole word said and then corrected is still forgiven', function () {
    expect(grade('have everlasting life', 'have eternal everlasting life', Strictness::Standard)->errors)->toBe(0);
});

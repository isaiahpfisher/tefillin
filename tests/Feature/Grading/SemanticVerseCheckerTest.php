<?php

use App\Enums\Grade;
use App\Enums\Strictness;
use App\Grading\Aligner;
use App\Grading\GradedPassage;
use App\Grading\GradingSettings;
use App\Grading\Meaning\ClauseStatus;
use App\Grading\Meaning\FakeSimilarityScorer;
use App\Grading\Meaning\MeaningCheck;
use App\Grading\Meaning\MeaningOutcome;
use App\Grading\Meaning\SemanticVerseChecker;
use App\Grading\Normalizer;
use App\Grading\RecitationGrader;
use App\Grading\RecitationRules;

const JOHN_316 = 'For God so loved the world, that he gave his only begotten Son, that whosoever believeth in him should not perish, but have everlasting life.';

beforeEach(function () {
    $this->scorer = new FakeSimilarityScorer;
    config(['tefillin.meaning.threshold' => 0.85, 'tefillin.meaning.thresholds' => []]);
});

/**
 * @param  non-empty-list<string>  $texts
 */
function gradeMeaning(array $texts, string $said, array $hinted = []): GradedPassage
{
    $normalizer = new Normalizer;

    return (new RecitationGrader($normalizer, new Aligner, new RecitationRules($normalizer)))
        ->gradePassage($texts, $said, new GradingSettings(Strictness::Meaning, 95), $hinted);
}

function checkMeaning(array $texts, string $said, array $hinted = [], ?string $translation = null): MeaningCheck
{
    return (new SemanticVerseChecker(test()->scorer))->check(gradeMeaning($texts, $said, $hinted), $texts, $hinted, $translation);
}

test('the word stage of Meaning mode is Standard', function () {
    $said = 'for god loved a world that he gave his only begotten son';
    $normalizer = new Normalizer;
    $grader = new RecitationGrader($normalizer, new Aligner, new RecitationRules($normalizer));
    $target = 'For God so loved the world, that he gave his only begotten Son';

    expect($grader->gradeUnit($target, $said, new GradingSettings(Strictness::Meaning, 95))->accuracy)
        ->toBe($grader->gradeUnit($target, $said, new GradingSettings(Strictness::Standard, 95))->accuracy);
});

test('a recitation that passes word for word is never sent', function () {
    $check = checkMeaning([JOHN_316], JOHN_316);

    expect($check->units[0]->outcome)->toBe(MeaningOutcome::NotNeeded)
        ->and($check->graded->units[0]->grade)->toBe(Grade::Easy)
        ->and($this->scorer->calls())->toBe([]);
});

test('a paraphrase that keeps the meaning is graded Good, with its word accuracy kept', function () {
    $said = 'god loved the world so much that he gave his one and only son so that whoever believes in him will not perish but have eternal life';
    $before = gradeMeaning([JOHN_316], $said)->units[0];

    $check = checkMeaning([JOHN_316], $said);

    expect($before->grade)->toBe(Grade::Again)
        ->and($check->units[0]->outcome)->toBe(MeaningOutcome::Passed)
        ->and($check->graded->units[0]->grade)->toBe(Grade::Good)
        ->and($check->graded->units[0]->accuracy)->toBe($before->accuracy)
        ->and($check->units[0]->model)->toBe('fake');
});

test('clauses are modernized and sent in one batch; word-perfect clauses are not sent', function () {
    $said = 'for god so loved the world that he gave his only begotten son that whoever believes in him will not die but live forever';

    checkMeaning([JOHN_316], $said);

    expect($this->scorer->calls())->toHaveCount(1)
        ->and($this->scorer->calls()[0])->toBe([
            ['reference' => 'that whoever believes in him should not perish', 'attempt' => 'that whoever believes in him will not die'],
            ['reference' => 'but have everlasting life', 'attempt' => 'but live forever'],
        ]);
});

test('every clause of a passage goes in a single request', function () {
    $texts = ['The LORD is my shepherd; I shall not want.', 'He maketh me to lie down in green pastures: he leadeth me beside the still waters.'];

    checkMeaning($texts, 'the lord is my shepherd i will lack nothing he lets me lie down in green fields he leads me beside calm waters');

    expect($this->scorer->calls())->toHaveCount(1)
        ->and(count($this->scorer->calls()[0]))->toBeGreaterThan(1);
});

test('a clause below the threshold fails the unit', function () {
    $this->scorer->willReturn(0.6);

    $check = checkMeaning([JOHN_316], 'god loved the world so much that he gave his one and only son so that whoever believes in him will not perish but have eternal life');

    expect($check->units[0]->outcome)->toBe(MeaningOutcome::Rejected)
        ->and($check->graded->units[0]->grade)->toBe(Grade::Again)
        ->and(array_column(array_map(fn ($c) => $c->toArray(), $check->units[0]->clauses), 'status'))->toContain(ClauseStatus::Failed->value);
});

test('the translation threshold decides a borderline clause', function (?string $translation, MeaningOutcome $outcome) {
    config(['tefillin.meaning.thresholds' => ['KJV' => 0.75]]);
    $this->scorer->willReturn(0.8);

    $check = checkMeaning([JOHN_316], 'god loved the world so much that he gave his one and only son so that whoever believes in him will not perish but have eternal life', translation: $translation);

    expect($check->units[0]->outcome)->toBe($outcome);
})->with([
    'KJV, threshold 0.75' => ['kjv', MeaningOutcome::Passed],
    'no translation, threshold 0.85' => [null, MeaningOutcome::Rejected],
]);

test('a dropped negation fails the clause without asking the service', function () {
    $check = checkMeaning(['I shall not want, for the LORD is my shepherd.'], 'i shall want for the lord is my shepherd');

    expect($check->units[0]->outcome)->toBe(MeaningOutcome::Rejected)
        ->and($check->units[0]->clauses[0]->status)->toBe(ClauseStatus::Negation)
        ->and($check->units[0]->clauses[0]->detail)->toBe('not')
        ->and($this->scorer->calls())->toBe([]);
});

test('a swapped name fails the clause', function () {
    $check = checkMeaning(['And Jesus said unto Simon Peter, Follow me and I will make you fishers of men.'], 'and jesus told simon paul to follow him and he would make him a fisher of men');

    $statuses = array_map(fn ($clause) => $clause->status, $check->units[0]->clauses);

    expect($check->units[0]->outcome)->toBe(MeaningOutcome::Rejected)
        ->and($statuses)->toContain(ClauseStatus::MissingName);
});

test('a vaguely related sentence fails the word-overlap floor', function () {
    $check = checkMeaning(['The LORD is my shepherd; I shall not want.'], 'somebody takes care of sheep and i do not need anything');

    expect($check->units[0]->outcome)->toBe(MeaningOutcome::Rejected)
        ->and($check->units[0]->clauses[0]->status)->toBe(ClauseStatus::LowOverlap);
});

test('a clause with a hinted word is not excused', function () {
    $check = checkMeaning(['The LORD is my shepherd; I shall not want.'], 'the lord is my guide i will never lack', hinted: [4]);

    expect($check->units[0]->outcome)->toBe(MeaningOutcome::Rejected)
        ->and($check->units[0]->clauses[0]->status)->toBe(ClauseStatus::Hinted);
});

test('skipped units are not checked and stay Again', function () {
    $check = checkMeaning(['For God so loved the world,', 'that he gave his only begotten Son,'], 'for god so loved the world');

    expect($check->units[1]->outcome)->toBe(MeaningOutcome::NotChecked)
        ->and($check->graded->units[1]->grade)->toBe(Grade::Again)
        ->and($check->passage->outcome)->toBe(MeaningOutcome::NotChecked);
});

test('a passage passes once every unit passes', function () {
    $texts = ['The LORD is my shepherd; I shall not want.', 'He maketh me to lie down in green pastures: he leadeth me beside the still waters.'];

    $check = checkMeaning($texts, 'the lord is my shepherd and i will not lack anything he makes me lie down in green fields and he leads me beside quiet waters');

    expect($check->passage->outcome)->toBe(MeaningOutcome::Passed)
        ->and($check->graded->passage->grade)->toBe(Grade::Good);
});

test('if the service is down the word grade stands', function () {
    $this->scorer->willFail();
    $said = 'god loved the world so much that he gave his one and only son so that whoever believes in him will not perish but have eternal life';

    $check = checkMeaning([JOHN_316], $said);

    expect($check->units[0]->outcome)->toBe(MeaningOutcome::Unavailable)
        ->and($check->graded->units[0]->grade)->toBe(Grade::Again)
        ->and($check->units[0]->toArray()['clauses'])->not->toBeEmpty();
});

test('a name moved to another clause by rewording is still said', function () {
    $check = checkMeaning(
        ['And we know that for those who love God all things work together for good, for those who are called according to his purpose.'],
        'and we know that all things work together for good for those who love god and are called according to his purpose',
    );

    $statuses = array_map(fn ($clause) => $clause->status, $check->units[0]->clauses);

    expect($statuses)->not->toContain(ClauseStatus::MissingName);
});

test('a dropped negation fails a recitation that passed word for word', function () {
    $said = 'for god so loved the world that he gave his only begotten son that whosoever believeth in him should perish but have everlasting life';
    $before = gradeMeaning([JOHN_316], $said)->units[0];

    $check = checkMeaning([JOHN_316], $said);
    $negations = array_values(array_filter($check->units[0]->clauses, fn ($clause) => $clause->status === ClauseStatus::Negation));

    expect($before->grade)->not->toBe(Grade::Again)
        ->and($check->units[0]->outcome)->toBe(MeaningOutcome::Overturned)
        ->and($check->graded->units[0]->grade)->toBe(Grade::Again)
        ->and($check->graded->units[0]->accuracy)->toBe($before->accuracy)
        ->and($negations)->toHaveCount(1)
        ->and($negations[0]->detail)->toBe('not')
        ->and($check->passage->outcome)->toBe(MeaningOutcome::Overturned)
        ->and($check->graded->passage->grade)->toBe(Grade::Again)
        ->and($this->scorer->calls())->toBe([]);
});

test('an added negation fails a recitation that passed word for word', function () {
    $check = checkMeaning([JOHN_316], 'for god never loved the world that he gave his only begotten son that whosoever believeth in him should not perish but have everlasting life');

    expect($check->units[0]->outcome)->toBe(MeaningOutcome::Overturned)
        ->and($check->graded->units[0]->grade)->toBe(Grade::Again);
});

test('other mistakes in a recitation that passed word for word stand', function () {
    $said = 'for god so loved the world that he gave his only begotten son that whosoever believeth in him should not perish but have eternal life';

    $check = checkMeaning([JOHN_316], $said);

    expect($check->units[0]->outcome)->toBe(MeaningOutcome::NotNeeded)
        ->and($check->graded->units[0]->grade)->toBe(gradeMeaning([JOHN_316], $said)->units[0]->grade)
        ->and($check->passage->outcome)->toBe(MeaningOutcome::NotNeeded);
});

test('a passage that passed word for word fails when a unit dropped a negation', function () {
    $texts = ['For God so loved the world, that he gave his only begotten Son,', 'that whosoever believeth in him should not perish, but have everlasting life.'];
    $said = 'for god so loved the world that he gave his only begotten son that whosoever believeth in him should perish but have everlasting life';

    $check = checkMeaning($texts, $said);

    expect(gradeMeaning($texts, $said)->passage->grade)->not->toBe(Grade::Again)
        ->and($check->passage->outcome)->toBe(MeaningOutcome::Overturned)
        ->and($check->graded->passage->grade)->toBe(Grade::Again);
});

test('a word moved within a clause still counts where it was said', function () {
    $check = checkMeaning(
        ['Have not I commanded thee? Be strong and of a good courage; be not afraid, neither be thou dismayed: for the LORD thy God is with thee whithersoever thou goest.'],
        'have i not commanded you be strong and courageous do not be afraid or discouraged for the lord your god is with you wherever you go',
    );

    $statuses = array_map(fn ($clause) => $clause->status, $check->units[0]->clauses);

    expect($statuses)->not->toContain(ClauseStatus::Negation)
        ->and($check->units[0]->outcome)->toBe(MeaningOutcome::Passed);
});

test('a real self-correction is still left out of what was said', function () {
    $this->scorer->willReturn(0.9);

    checkMeaning(['The LORD is my shepherd; I shall not want.'], 'the lord is my sheep shepherd i will lack nothing');

    expect(collect($this->scorer->calls()[0] ?? [])->pluck('attempt')->implode(' '))->not->toContain('sheep');
});

test('a clause that scores low passes if it keeps its meaning with the clauses either side', function () {
    $this->scorer->willReturn(0.2, 'but have everlasting life');

    $check = checkMeaning([JOHN_316], 'for god so loved the world that he gave his only begotten son that whoever believes in him will not die but live forever');

    expect($check->units[0]->outcome)->toBe(MeaningOutcome::Passed)
        ->and($this->scorer->calls())->toHaveCount(2)
        ->and($this->scorer->calls()[1])->toBe([
            ['reference' => 'that whoever believes in him should not perish but have everlasting life', 'attempt' => 'that whoever believes in him will not die but live forever'],
        ]);
});

test('a clause still fails if the clauses either side do not rescue it', function () {
    $this->scorer
        ->willReturn(0.2, 'but have everlasting life')
        ->willReturn(0.1, 'that whoever believes in him should not perish but have everlasting life');

    $check = checkMeaning([JOHN_316], 'for god so loved the world that he gave his only begotten son that whoever believes in him will not die but live forever');

    expect($check->units[0]->outcome)->toBe(MeaningOutcome::Rejected)
        ->and(array_slice($check->units[0]->clauses, -1)[0]->score)->toBe(0.2);
});

test('only clauses that scored low are scored again', function () {
    checkMeaning([JOHN_316], 'for god so loved the world that he gave his only begotten son that whoever believes in him will not die but live forever');

    expect($this->scorer->calls())->toHaveCount(1);
});

test('a clause with nothing said for it gets no second chance', function () {
    $this->scorer->willReturn(0.1, 'and his righteousness');

    $check = checkMeaning(
        ['But seek ye first the kingdom of God, and his righteousness; and all these things shall be added unto you.'],
        'but seek first the kingdom of god and all these things will be added to you',
    );

    expect($check->units[0]->outcome)->toBe(MeaningOutcome::Rejected)
        ->and($this->scorer->calls())->toHaveCount(1);
});

<?php

use App\Bible\Book;
use App\Enums\Grade;
use App\Grading\Judge\Note;
use App\Grading\Judge\NoteKind;
use App\Grading\Judge\Verdict;
use App\Models\Attempt;
use App\Models\ReviewState;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use App\Scheduling\RecordAttempt;
use App\Scheduling\Scheduler;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create(['timezone' => 'America/Chicago']);
    $this->kjv = Translation::factory()->create(['code' => 'KJV']);
    $this->unit = Unit::factory()->scripture(Book::John, 11, 35, $this->kjv)->for($this->user)->create();
    $this->scheduler = app(Scheduler::class);
});

function chicago(string $local): CarbonImmutable
{
    return CarbonImmutable::parse($local, 'America/Chicago');
}

function wordPerfect(string $said = 'Jesus wept'): Verdict
{
    return new Verdict(100, $said, 'Word for word.');
}

test('an item has no schedule until its first recitation, which sets the interval', function () {
    expect($this->unit->reviewState)->toBeNull();

    $state = $this->scheduler->record($this->unit, Grade::Good, chicago('2026-10-26 12:00'));

    expect($state->interval_days)->toBe(1)
        ->and($state->last_reviewed_on)->toBe('2026-10-26')
        ->and($state->due_on)->toBe('2026-10-27')
        ->and($state->reviews)->toBe(1)
        ->and($state->user_id)->toBe($this->user->id);
});

test('due dates follow the 4 AM practice day', function () {
    $state = $this->scheduler->record($this->unit, Grade::Good, chicago('2026-10-27 01:00'));

    expect($state->last_reviewed_on)->toBe('2026-10-26')
        ->and($state->due_on)->toBe('2026-10-27');
});

test('later reviews update the same schedule and grow the interval', function () {
    $this->scheduler->record($this->unit, Grade::Good, chicago('2026-10-26 12:00'));
    $state = $this->scheduler->record($this->unit, Grade::Good, chicago('2026-10-27 12:00'));

    expect(ReviewState::count())->toBe(1)
        ->and($state->reviews)->toBe(2)
        ->and($state->interval_days)->toBeGreaterThan(1);
});

test('free practice before an item is due still counts', function () {
    $first = $this->scheduler->record($this->unit, Grade::Easy, chicago('2026-10-26 12:00'));
    $stability = $first->stability;

    $early = $this->scheduler->record($this->unit, Grade::Good, chicago('2026-10-27 12:00'));

    expect($early->reviews)->toBe(2)
        ->and($early->stability)->not->toBe($stability);
});

test('a lapse shortens the interval', function () {
    $this->scheduler->record($this->unit, Grade::Good, chicago('2026-10-26 12:00'));
    $this->scheduler->record($this->unit, Grade::Good, chicago('2026-10-27 12:00'));
    $before = $this->scheduler->record($this->unit, Grade::Good, chicago('2026-10-30 12:00'))->interval_days;
    $state = $this->scheduler->record($this->unit, Grade::Again, chicago('2026-11-07 12:00'));

    expect($state->interval_days)->toBeLessThan($before);
});

test('only the first recitation of a day moves the schedule', function () {
    $first = $this->scheduler->apply($this->unit, Grade::Good, chicago('2026-10-26 12:00'));
    $again = $this->scheduler->apply($this->unit, Grade::Good, chicago('2026-10-26 18:00'));
    $failed = $this->scheduler->apply($this->unit, Grade::Again, chicago('2026-10-26 19:00'));

    expect($first->counted)->toBeTrue()
        ->and($first->intervalBefore)->toBeNull()
        ->and($again->counted)->toBeFalse()
        ->and($failed->counted)->toBeFalse()
        ->and($failed->state->fresh()->reviews)->toBe(1)
        ->and($failed->state->fresh()->due_on)->toBe('2026-10-27');

    $next = $this->scheduler->apply($this->unit->fresh(), Grade::Good, chicago('2026-10-27 12:00'));

    expect($next->counted)->toBeTrue()
        ->and($next->intervalBefore)->toBe(1)
        ->and($next->state->interval_days)->toBeGreaterThan(1);
});

test('perfect recitations grow the gaps steadily, never past 180 days', function () {
    $day = chicago('2026-01-01 12:00');
    $intervals = [];

    for ($i = 0; $i < 10; $i++) {
        $state = $this->scheduler->record($this->unit->fresh(), Grade::Good, $day);
        $intervals[] = $state->interval_days;
        $day = $day->addDays($state->interval_days);
    }

    expect(array_slice($intervals, 0, 4))->toBe([1, 3, 8, 19])
        ->and(max($intervals))->toBe(180);
});

test('reviews come back sooner at the more-often pace', function () {
    $often = User::factory()->create(['review_pace' => 'often']);
    $unit = Unit::factory()->scripture(Book::John, 11, 35, $this->kjv)->for($often)->create();
    $this->scheduler->record($this->unit, Grade::Good, chicago('2026-10-26 12:00'));
    $this->scheduler->record($unit, Grade::Good, chicago('2026-10-26 12:00'));

    $standard = $this->scheduler->record($this->unit->fresh(), Grade::Good, chicago('2026-10-27 12:00'));
    $sooner = $this->scheduler->record($unit->fresh(), Grade::Good, chicago('2026-10-27 12:00'));

    expect($sooner->interval_days)->toBeLessThan($standard->interval_days);
});

test('a time zone change that moves the date backward is not a negative gap', function () {
    $this->scheduler->record($this->unit, Grade::Good, chicago('2026-10-26 12:00'));
    $this->user->update(['timezone' => 'Pacific/Honolulu']);
    $unit = $this->unit->fresh();

    $state = $this->scheduler->record($unit, Grade::Good, CarbonImmutable::parse('2026-10-26 13:00', 'UTC'));

    expect($state->reviews)->toBe(2);
});

test('the due scope compares against the practice day', function () {
    $this->scheduler->record($this->unit, Grade::Good, chicago('2026-10-26 12:00'));

    $this->travelTo(chicago('2026-10-27 03:00')); // Still practice day 10-26.
    expect(ReviewState::dueBy($this->user->today())->count())->toBe(0);

    $this->travelTo(chicago('2026-10-27 04:00'));
    expect(ReviewState::dueBy($this->user->today())->count())->toBe(1);
});

test('maturity means an interval over 21 days', function (int $days, bool $mature) {
    expect((new ReviewState(['interval_days' => $days]))->isMature())->toBe($mature);
})->with([[21, false], [22, true]]);

test('reset schedule starts the item fresh and keeps its history', function () {
    app(RecordAttempt::class)->forUnit($this->unit, wordPerfect(), 100, 85, 'Jesus wept.');

    $this->scheduler->reset($this->unit);

    expect($this->unit->fresh()->reviewState)->toBeNull()
        ->and($this->unit->attempts()->count())->toBe(1);
});

test('a unit attempt records everything in §8.1 and updates the schedule', function () {
    $verdict = new Verdict(50, 'Jesus cried', 'One word changed.', [
        new Note(NoteKind::Changed, 'wept', 'Jesus wept.', 'cried', true, 'A different word.'),
    ]);

    $attempt = app(RecordAttempt::class)->forUnit($this->unit, $verdict, 50, 85, 'Jesus wept.', [], chicago('2026-10-27 01:00'));
    $attempt = $attempt->fresh();

    expect($attempt->practiced_on)->toBe('2026-10-26')
        ->and($attempt->user_id)->toBe($this->user->id)
        ->and($attempt->translation_id)->toBe($this->kjv->id)
        ->and($attempt->threshold)->toBe(85)
        ->and($attempt->accuracy)->toBe(50.0)
        ->and($attempt->grade)->toBe(Grade::Again)
        ->and($attempt->transcript)->toBe('Jesus cried')
        ->and($attempt->target_text)->toBe('Jesus wept.')
        ->and($attempt->summary)->toBe('One word changed.')
        ->and($attempt->notes)->toBe([
            ['kind' => 'changed', 'reference' => 'wept', 'context' => 'Jesus wept.', 'said' => 'cried', 'counts' => true, 'note' => 'A different word.'],
        ])
        ->and($attempt->hinted)->toBe([])
        ->and($this->unit->fresh()->reviewState->reviews)->toBe(1)
        ->and($this->unit->fresh()->reviewState->last_reviewed_on)->toBe('2026-10-26');
});

test('the grade comes from the score after hints, not the judge\'s score', function () {
    // The judge heard it word for word, but one of two words was hinted.
    $attempt = app(RecordAttempt::class)->forUnit($this->unit, wordPerfect(), 50.0, 85, 'Jesus wept.', ['wept.'])->fresh();

    expect($attempt->accuracy)->toBe(50.0)
        ->and($attempt->grade)->toBe(Grade::Again)
        ->and($attempt->hinted)->toBe(['wept.'])
        ->and($this->unit->fresh()->reviewState->interval_days)->toBe(1);
});

test('scores are rounded to one decimal place', function () {
    $attempt = app(RecordAttempt::class)->forUnit($this->unit, wordPerfect(), 100 - 100 / 3, 50, 'Jesus wept.')->fresh();

    expect($attempt->accuracy)->toBe(66.7)
        ->and($attempt->grade)->toBe(Grade::Hard);
});

test('grades are banded by the passing score', function (float $score, int $threshold, Grade $grade) {
    expect(Grade::forScore($score, $threshold))->toBe($grade);
})->with([
    'below the passing score' => [84.9, 85, Grade::Again],
    'just passing' => [85, 85, Grade::Hard],
    'a slip is still hard' => [97.9, 85, Grade::Hard],
    'good from 98' => [98, 85, Grade::Good],
    'a perfect score that still fails a passing score of 100' => [99.9, 100, Grade::Again],
    'perfect is good, never easy' => [100, 100, Grade::Good],
    'a low passing score is still hard' => [60, 50, Grade::Hard],
]);

test('ESV attempts keep what was said and the notes but no target text', function () {
    $esv = Translation::esv();
    $unit = Unit::factory()->scripture(Book::John, 11, 35, $esv)->for($this->user)->create();
    $verdict = new Verdict(50, 'Jesus', 'A word was missed.', [
        new Note(NoteKind::Missed, 'wept', 'Jesus wept.', '', true, 'Not said'),
    ]);

    $attempt = app(RecordAttempt::class)->forUnit($unit, $verdict, 50, 85, 'Jesus wept.')->fresh();

    expect($attempt->target_text)->toBeNull()
        ->and($attempt->transcript)->toBe('Jesus')
        ->and(array_column($attempt->notes, 'reference'))->toBe(['wept']);
});

test('a failed save leaves neither an attempt nor a schedule change', function () {
    $this->mock(Scheduler::class)->shouldReceive('apply')->andThrow(new RuntimeException('boom'));

    expect(fn () => app(RecordAttempt::class)->forUnit($this->unit, wordPerfect(), 100, 85, 'Jesus wept.'))
        ->toThrow(RuntimeException::class, 'boom');

    expect(Attempt::count())->toBe(0)
        ->and(ReviewState::count())->toBe(0);
});

test('deleting items or accounts removes schedules and attempts', function () {
    app(RecordAttempt::class)->forUnit($this->unit, wordPerfect(), 100, 85, 'Jesus wept.');

    $this->unit->delete();
    expect(ReviewState::count())->toBe(0)->and(Attempt::count())->toBe(0);

    $other = Unit::factory()->scripture(Book::John, 3, 16, $this->kjv)->for($this->user)->create();
    app(RecordAttempt::class)->forUnit($other, wordPerfect(), 100, 85, 'Jesus wept.');

    $this->user->delete();
    expect(ReviewState::count())->toBe(0)->and(Attempt::count())->toBe(0);
});

<?php

use App\Bible\Book;
use App\Enums\Grade;
use App\Enums\Strictness;
use App\Enums\WordStatus;
use App\Grading\GradingSettings;
use App\Grading\RecitationGrader;
use App\Library\AddScripture;
use App\Models\Attempt;
use App\Models\Passage;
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
    $this->settings = new GradingSettings(Strictness::Verbatim, 95);
});

function chicago(string $local): CarbonImmutable
{
    return CarbonImmutable::parse($local, 'America/Chicago');
}

test('an item has no schedule until its first recitation, which sets the interval', function () {
    expect($this->unit->reviewState)->toBeNull();

    $state = $this->scheduler->record($this->unit, Grade::Good, chicago('2026-10-26 12:00'));

    expect($state->interval_days)->toBe(2)
        ->and($state->last_reviewed_on)->toBe('2026-10-26')
        ->and($state->due_on)->toBe('2026-10-28')
        ->and($state->reviews)->toBe(1)
        ->and($state->user_id)->toBe($this->user->id);
});

test('due dates follow the 4 AM practice day', function () {
    $state = $this->scheduler->record($this->unit, Grade::Good, chicago('2026-10-27 01:00'));

    expect($state->last_reviewed_on)->toBe('2026-10-26')
        ->and($state->due_on)->toBe('2026-10-28');
});

test('later reviews update the same schedule and grow the interval', function () {
    $this->scheduler->record($this->unit, Grade::Good, chicago('2026-10-26 12:00'));
    $state = $this->scheduler->record($this->unit, Grade::Good, chicago('2026-10-28 12:00'));

    expect(ReviewState::count())->toBe(1)
        ->and($state->reviews)->toBe(2)
        ->and($state->interval_days)->toBeGreaterThan(2);
});

test('free practice before an item is due still counts', function () {
    $first = $this->scheduler->record($this->unit, Grade::Easy, chicago('2026-10-26 12:00'));
    $stability = $first->stability;

    $early = $this->scheduler->record($this->unit, Grade::Good, chicago('2026-10-27 12:00'));

    expect($early->reviews)->toBe(2)
        ->and($early->stability)->not->toBe($stability);
});

test('a lapse shortens the interval', function () {
    $this->scheduler->record($this->unit, Grade::Easy, chicago('2026-10-26 12:00'));
    $state = $this->scheduler->record($this->unit, Grade::Again, chicago('2026-11-03 12:00'));

    expect($state->interval_days)->toBeLessThan(8);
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

    $this->travelTo(chicago('2026-10-28 03:00')); // Still practice day 10-27.
    expect(ReviewState::dueBy($this->user->today())->count())->toBe(0);

    $this->travelTo(chicago('2026-10-28 04:00'));
    expect(ReviewState::dueBy($this->user->today())->count())->toBe(1);
});

test('maturity means an interval over 21 days', function (int $days, bool $mature) {
    expect((new ReviewState(['interval_days' => $days]))->isMature())->toBe($mature);
})->with([[21, false], [22, true]]);

test('reset schedule starts the item fresh and keeps its history', function () {
    $result = app(RecitationGrader::class)->gradeUnit('Jesus wept.', 'jesus wept', $this->settings);
    app(RecordAttempt::class)->forUnit($this->unit, $result, $this->settings, 'Jesus wept.', 'jesus wept');

    $this->scheduler->reset($this->unit);

    expect($this->unit->fresh()->reviewState)->toBeNull()
        ->and($this->unit->attempts()->count())->toBe(1);
});

test('a unit attempt records everything in §8.1 and updates the schedule', function () {
    $result = app(RecitationGrader::class)->gradeUnit('Jesus wept.', 'jesus cried', $this->settings);

    $attempt = app(RecordAttempt::class)->forUnit($this->unit, $result, $this->settings, 'Jesus wept.', 'jesus cried', chicago('2026-10-27 01:00'));
    $attempt = $attempt->fresh();

    expect($attempt->practiced_on)->toBe('2026-10-26')
        ->and($attempt->translation_id)->toBe($this->kjv->id)
        ->and($attempt->strictness)->toBe(Strictness::Verbatim)
        ->and($attempt->threshold)->toBe(95)
        ->and($attempt->accuracy)->toBe(50.0)
        ->and($attempt->grade)->toBe(Grade::Again)
        ->and($attempt->transcript)->toBe('jesus cried')
        ->and($attempt->target_text)->toBe('Jesus wept.')
        ->and($attempt->word_diffs[1])->toMatchArray(['status' => WordStatus::Substituted->value, 'target' => 'wept.', 'spoken' => 'cried', 'counts' => true])
        ->and($this->unit->fresh()->reviewState->reviews)->toBe(1);
});

test('a passage run grades and reschedules the passage and every unit', function () {
    app(AddScripture::class)($this->user, $this->kjv, 'Ps 23:1-2');
    $passage = Passage::sole();
    $units = array_values($passage->units->all());
    $texts = ['The LORD is my shepherd', 'He maketh me to lie down'];

    $result = app(RecitationGrader::class)->gradePassage($texts, 'the lord is my shepherd', $this->settings);
    $attempt = app(RecordAttempt::class)->forPassage($passage, $units, $result, $this->settings, $texts, 'the lord is my shepherd');

    $children = $attempt->unitAttempts()->orderBy('id')->get();

    expect($attempt->attemptable_type)->toBe('passage')
        ->and($attempt->transcript)->toBe('the lord is my shepherd')
        ->and($children)->toHaveCount(2)
        ->and($children[0]->grade)->toBe(Grade::Easy)
        ->and($children[1]->grade)->toBe(Grade::Again)
        ->and($passage->fresh()->reviewState->reviews)->toBe(1)
        ->and($units[0]->fresh()->reviewState->interval_days)->toBe(8)
        ->and($units[1]->fresh()->reviewState->interval_days)->toBe(1);
});

test('ESV attempts keep the transcript and word diff but no separate target text', function () {
    $esv = Translation::esv();
    $unit = Unit::factory()->scripture(Book::John, 11, 35, $esv)->for($this->user)->create();
    $target = 'Jesus wept.';

    $result = app(RecitationGrader::class)->gradeUnit($target, 'jesus', $this->settings);
    $attempt = app(RecordAttempt::class)->forUnit($unit, $result, $this->settings, $target, 'jesus')->fresh();

    expect($attempt->target_text)->toBeNull()
        ->and($attempt->transcript)->toBe('jesus')
        ->and(array_column($attempt->word_diffs, 'target'))->toBe(['Jesus', 'wept.'])
        ->and(array_column($attempt->word_diffs, 'status'))->toBe([WordStatus::Correct->value, WordStatus::Missing->value]);
});

test('a failed save leaves neither an attempt nor a schedule change', function () {
    $result = app(RecitationGrader::class)->gradeUnit('Jesus wept.', 'jesus wept', $this->settings);
    $this->mock(Scheduler::class)->shouldReceive('record')->andThrow(new RuntimeException('boom'));

    expect(fn () => app(RecordAttempt::class)->forUnit($this->unit, $result, $this->settings, 'Jesus wept.', 'jesus wept'))
        ->toThrow(RuntimeException::class);

    expect(Attempt::count())->toBe(0);
});

test('deleting items or accounts removes schedules and attempts', function () {
    $result = app(RecitationGrader::class)->gradeUnit('Jesus wept.', 'jesus wept', $this->settings);
    app(RecordAttempt::class)->forUnit($this->unit, $result, $this->settings, 'Jesus wept.', 'jesus wept');

    $this->unit->delete();
    expect(ReviewState::count())->toBe(0)->and(Attempt::count())->toBe(0);

    $other = Unit::factory()->scripture(Book::John, 3, 16, $this->kjv)->for($this->user)->create();
    app(RecordAttempt::class)->forUnit($other, $result, $this->settings, 'Jesus wept.', 'jesus wept');

    $this->user->delete();
    expect(ReviewState::count())->toBe(0)->and(Attempt::count())->toBe(0);
});

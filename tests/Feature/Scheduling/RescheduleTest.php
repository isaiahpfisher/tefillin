<?php

use App\Bible\Book;
use App\Enums\Grade;
use App\Models\Attempt;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function pastAttempt(Unit $unit, string $on, float $accuracy, Grade $grade): Attempt
{
    return $unit->attempts()->create([
        'user_id' => $unit->user_id,
        'translation_id' => $unit->translation_id,
        'threshold' => 85,
        'accuracy' => $accuracy,
        'grade' => $grade,
        'practiced_on' => $on,
    ]);
}

test('it re-grades past recitations and rebuilds the schedule under the current rules', function () {
    $user = User::factory()->create();
    $unit = Unit::factory()->scripture(Book::John, 11, 35, Translation::factory()->create())->for($user)->create();
    // Graded under the old bands: perfect was Easy, and 92% was Good.
    $first = pastAttempt($unit, '2026-01-01', 100, Grade::Easy);
    $repeat = pastAttempt($unit, '2026-01-01', 100, Grade::Easy);
    $slip = pastAttempt($unit, '2026-01-09', 92, Grade::Good);
    $unit->reviewState()->create([
        'user_id' => $user->id, 'stability' => 400, 'difficulty' => 3, 'interval_days' => 397,
        'last_reviewed_on' => '2026-01-09', 'due_on' => '2027-02-10', 'reviews' => 3,
    ]);

    $this->artisan('tefillin:reschedule')->assertSuccessful();

    $state = $unit->fresh()->reviewState;

    expect($first->fresh()->grade)->toBe(Grade::Good)
        ->and($first->fresh()->interval_after)->toBe(1)
        ->and($repeat->fresh()->counted)->toBeFalse()
        ->and($slip->fresh()->grade)->toBe(Grade::Hard)
        ->and($slip->fresh()->interval_before)->toBe(1)
        ->and($state->reviews)->toBe(2)
        ->and($state->interval_days)->toBeLessThan(30)
        ->and($state->due_on)->toBe(CarbonImmutable::parse('2026-01-09')->addDays($state->interval_days)->toDateString());
});

test('it can be limited to some users', function () {
    $kjv = Translation::factory()->create();
    [$one, $two] = User::factory()->count(2)->create();
    $mine = Unit::factory()->scripture(Book::John, 11, 35, $kjv)->for($one)->create();
    $theirs = Unit::factory()->scripture(Book::John, 11, 35, $kjv)->for($two)->create();
    pastAttempt($mine, '2026-01-01', 100, Grade::Easy);
    pastAttempt($theirs, '2026-01-01', 100, Grade::Easy);

    $this->artisan('tefillin:reschedule', ['--user' => [$one->id]])->assertSuccessful();

    expect($mine->fresh()->reviewState)->not->toBeNull()
        ->and($theirs->fresh()->reviewState)->toBeNull();
});

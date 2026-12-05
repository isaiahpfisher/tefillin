<?php

use App\Enums\Grade;
use App\Scheduling\Fsrs;

// Vectors from py-fsrs tests/test_basic.py (default parameters, fuzz off).

test('it matches the reference memory state vector', function () {
    $fsrs = new Fsrs;
    $state = null;

    $reviews = [[Grade::Again, 0], [Grade::Good, 0], [Grade::Good, 1], [Grade::Good, 3], [Grade::Good, 8], [Grade::Good, 21]];

    foreach ($reviews as [$grade, $elapsed]) {
        $state = $fsrs->review($state, $grade, $elapsed);
    }

    expect($state->stability)->toEqualWithDelta(53.62691, 1e-4)
        ->and($state->difficulty)->toEqualWithDelta(6.3574867, 1e-4);
});

test('it matches the reference interval history', function () {
    // The reference aims for 90% recall with no practical maximum.
    $fsrs = new Fsrs(36500);
    $state = null;

    // [grade, days since the last review, expected interval]. Null is where the
    // reference is on a sub-day learning step, which this app doesn't use.
    $reviews = [
        [Grade::Good, 0, null],
        [Grade::Good, 0, 2],
        [Grade::Good, 2, 11],
        [Grade::Good, 11, 46],
        [Grade::Good, 46, 163],
        [Grade::Good, 163, 498],
        [Grade::Again, 498, null],
        [Grade::Again, 0, null],
        [Grade::Good, 0, 2],
        [Grade::Good, 2, 4],
        [Grade::Good, 4, 7],
        [Grade::Good, 7, 12],
        [Grade::Good, 12, 21],
    ];

    foreach ($reviews as [$grade, $elapsed, $expected]) {
        $state = $fsrs->review($state, $grade, $elapsed);

        if ($expected !== null) {
            expect($fsrs->interval($state->stability, 0.9))->toBe($expected);
        }
    }
});

test('the first recitation sets the initial interval, at least a day', function (Grade $grade, int $days) {
    $fsrs = new Fsrs;

    expect($fsrs->interval($fsrs->review(null, $grade, 0)->stability))->toBe($days);
})->with([[Grade::Again, 1], [Grade::Hard, 1], [Grade::Good, 1], [Grade::Easy, 3]]);

test('intervals stop at 180 days', function () {
    expect((new Fsrs)->interval(100000))->toBe(180)
        ->and((new Fsrs(36500))->interval(100000, 0.9))->toBe(36500);
});

test('a higher recall target brings reviews back sooner', function () {
    $fsrs = new Fsrs;

    expect($fsrs->interval(30, 0.97))->toBeLessThan($fsrs->interval(30, 0.95))
        ->and($fsrs->interval(30, 0.95))->toBeLessThan($fsrs->interval(30, 0.9));
});

test('a same-day Hard review does not reduce stability', function () {
    $fsrs = new Fsrs;
    $first = $fsrs->review(null, Grade::Good, 0);

    expect($fsrs->review($first, Grade::Hard, 0)->stability)->toBe($first->stability);
});

test('reviewing early grows stability less than reviewing on time', function () {
    $fsrs = new Fsrs;
    $state = $fsrs->review(null, Grade::Good, 0);

    expect($fsrs->review($state, Grade::Good, 1)->stability)
        ->toBeLessThan($fsrs->review($state, Grade::Good, 2)->stability);
});

test('better grades mean longer intervals', function () {
    $fsrs = new Fsrs;
    $state = $fsrs->review(null, Grade::Good, 0);

    $stabilities = array_map(fn (Grade $grade) => $fsrs->review($state, $grade, 2)->stability, Grade::cases());

    expect($stabilities)->toBe(collect($stabilities)->sort()->values()->all());
});

test('retrievability is 90% at the interval and falls with time', function () {
    $fsrs = new Fsrs;

    expect($fsrs->retrievability(10.0, 10))->toEqualWithDelta(0.9, 1e-9)
        ->and($fsrs->retrievability(10.0, 0))->toBe(1.0)
        ->and($fsrs->retrievability(10.0, 30))->toBeLessThan(0.9);
});

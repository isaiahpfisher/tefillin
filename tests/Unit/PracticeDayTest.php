<?php

use App\Support\PracticeDay;
use Carbon\CarbonImmutable;

function at(string $local, string $timezone = 'America/Chicago'): CarbonImmutable
{
    return CarbonImmutable::parse($local, $timezone);
}

test('the day rolls over at 4 AM local time', function (string $local, string $expectedDate) {
    expect(PracticeDay::containing(at($local), 'America/Chicago')->date)->toBe($expectedDate);
})->with([
    'late night counts toward the previous day' => ['2026-10-27 00:30', '2026-10-26'],
    'one minute before rollover' => ['2026-10-27 03:59:59', '2026-10-26'],
    'exactly at rollover' => ['2026-10-27 04:00', '2026-10-27'],
    'afternoon' => ['2026-10-27 15:00', '2026-10-27'],
    'just before midnight' => ['2026-10-27 23:59', '2026-10-27'],
]);

test('the moment is interpreted in the given time zone', function () {
    // 08:00 UTC is 03:00 in Chicago (still the previous day) but 17:00 in Tokyo.
    $moment = CarbonImmutable::parse('2026-10-27 08:00', 'UTC');

    expect(PracticeDay::containing($moment, 'America/Chicago')->date)->toBe('2026-10-26')
        ->and(PracticeDay::containing($moment, 'Asia/Tokyo')->date)->toBe('2026-10-27');
});

test('bounds run from 4 AM to 4 AM local, expressed in UTC', function () {
    $day = PracticeDay::of('2026-10-26', 'America/Chicago');

    expect($day->start->toIso8601String())->toBe('2026-10-26T09:00:00+00:00')
        ->and($day->end->toIso8601String())->toBe('2026-10-27T09:00:00+00:00');
});

test('contains is inclusive of the start and exclusive of the end', function () {
    $day = PracticeDay::of('2026-10-26', 'America/Chicago');

    expect($day->contains($day->start))->toBeTrue()
        ->and($day->contains($day->end->subSecond()))->toBeTrue()
        ->and($day->contains($day->end))->toBeFalse()
        ->and($day->contains($day->start->subSecond()))->toBeFalse();
});

test('spring forward: the day is 23 hours and early morning still maps correctly', function () {
    // Clocks jump from 2:00 to 3:00 AM on 2026-03-08 in Chicago, inside the
    // practice day named for 03-07 (03-07 4 AM → 03-08 4 AM).
    $day = PracticeDay::of('2026-03-07', 'America/Chicago');

    expect($day->start->diffInHours($day->end))->toBe(23.0)
        ->and(PracticeDay::containing(at('2026-03-08 04:30'), 'America/Chicago')->date)->toBe('2026-03-08')
        ->and(PracticeDay::containing(at('2026-03-08 03:30'), 'America/Chicago')->date)->toBe('2026-03-07');
});

test('fall back: the day is 25 hours', function () {
    // Clocks fall back from 2:00 to 1:00 AM on 2026-11-01 in Chicago.
    $day = PracticeDay::of('2026-10-31', 'America/Chicago');

    expect($day->start->diffInHours($day->end))->toBe(25.0)
        ->and(PracticeDay::containing(at('2026-11-01 01:30'), 'America/Chicago')->date)->toBe('2026-10-31');
});

test('consecutive days are contiguous', function () {
    $day = PracticeDay::of('2026-10-26', 'America/Chicago');

    expect($day->next()->date)->toBe('2026-10-27')
        ->and($day->next()->start)->toEqual($day->end)
        ->and($day->previous()->date)->toBe('2026-10-25')
        ->and($day->previous()->end)->toEqual($day->start);
});

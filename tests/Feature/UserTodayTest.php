<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

test("a user's today follows their time zone and the 4 AM rollover", function () {
    // 2026-10-27 08:00 UTC is 03:00 in Chicago.
    $this->travelTo(Carbon::parse('2026-10-27 08:00', 'UTC'));

    $chicago = User::factory()->create(['timezone' => 'America/Chicago']);
    $london = User::factory()->create(['timezone' => 'Europe/London']);

    expect($chicago->today()->date)->toBe('2026-10-26')
        ->and($london->today()->date)->toBe('2026-10-27');
});

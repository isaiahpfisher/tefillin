<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('pages list the services running on fake drivers', function () {
    config(['services.whisper.driver' => 'fake', 'services.esv.driver' => 'fake', 'services.claude.driver' => 'fake']);

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('fakeServices', ['whisper', 'esv', 'claude']));
});

test('real drivers are not listed', function () {
    config(['services.whisper.driver' => 'openai', 'services.esv.driver' => 'fake', 'services.claude.driver' => 'claude']);

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('fakeServices', ['esv']));
});

test('ESV is not listed while it is off', function () {
    config(['services.esv.enabled' => false, 'services.whisper.driver' => 'fake', 'services.esv.driver' => 'fake', 'services.claude.driver' => 'fake']);

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('fakeServices', ['whisper', 'claude']));
});

test('pages know whether ESV can be chosen', function (bool $enabled) {
    config(['services.esv.enabled' => $enabled]);

    $this->get(route('home'))->assertInertia(fn (Assert $page) => $page->where('esvEnabled', $enabled));
})->with([true, false]);

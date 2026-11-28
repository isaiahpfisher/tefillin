<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('pages list the services running on fake drivers', function () {
    config(['services.whisper.driver' => 'fake', 'services.esv.driver' => 'fake', 'services.meaning.driver' => 'fake']);

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('fakeServices', ['whisper', 'esv', 'meaning']));
});

test('real drivers are not listed', function () {
    config(['services.whisper.driver' => 'openai', 'services.esv.driver' => 'fake', 'services.meaning.driver' => 'http']);

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('fakeServices', ['esv']));
});

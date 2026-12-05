<?php

use App\Bible\Book;
use App\Enums\Grade;
use App\Models\ReviewState;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('the dashboard shows a summary of the user\'s progress', function () {
    $this->travelTo('2026-11-11 18:00:00'); // Noon in Chicago.
    $user = User::factory()->create(['timezone' => 'America/Chicago']);
    $kjv = Translation::factory()->create(['code' => 'KJV']);
    $verses = collect([16, 17, 18])->map(fn (int $verse) => Unit::factory()->scripture(Book::John, 3, $verse, $kjv)->for($user)->create());
    Unit::factory()->scripture(Book::John, 3, 19, $kjv)->for($user)->create(['archived_at' => now()]);

    $verses[0]->reviewState()->save(new ReviewState([
        'user_id' => $user->id, 'stability' => 30.0, 'difficulty' => 5.0, 'interval_days' => 30,
        'last_reviewed_on' => '2026-11-10', 'due_on' => '2026-12-10', 'reviews' => 3,
    ]));

    foreach ([[$verses[0], '2026-11-10'], [$verses[0], '2026-11-11'], [$verses[1], '2026-11-11']] as [$verse, $day]) {
        $verse->attempts()->create([
            'user_id' => $user->id, 'translation_id' => $kjv->id, 'threshold' => 85, 'accuracy' => 100.0,
            'grade' => Grade::Easy, 'transcript' => 'said', 'notes' => [], 'hinted' => [], 'practiced_on' => $day,
        ]);
    }

    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->component('dashboard')
        ->where('stats', ['streak' => 2, 'memorized' => 1, 'total' => 3, 'today' => 2, 'today_average' => 100])
        ->where('translation_id', $kjv->id));
});

test('a new user\'s dashboard starts from nothing, with KJV to add from', function () {
    $kjv = Translation::factory()->create(['code' => 'KJV']);

    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('stats', ['streak' => 0, 'memorized' => 0, 'total' => 0, 'today' => 0, 'today_average' => null])
        ->where('translation_id', $kjv->id)
        ->where('has_library', false)
        ->where('items', []));
});

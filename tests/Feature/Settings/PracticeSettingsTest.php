<?php

use App\Bible\Book;
use App\Enums\GradingMode;
use App\Enums\ReviewPace;
use App\Models\Document;
use App\Models\Section;
use App\Models\TranscriptionUsage;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->esv = Translation::factory()->esv()->create();
    $this->kjv = Translation::factory()->create(['code' => 'KJV']);
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

function practiceForm(array $overrides = []): array
{
    return [
        'default_translation_id' => Translation::where('code', 'ESV')->value('id'),
        'grading_mode' => 'meaning',
        'threshold' => 90,
        'live_feedback' => '1',
        'auto_end_seconds' => 3,
        'stall_seconds' => 30,
        'new_per_day' => 3,
        'review_pace' => 'often',
        ...$overrides,
    ];
}

test('guests are redirected to log in', function () {
    auth()->logout();

    $this->get(route('practice.edit'))->assertRedirect(route('login'));
    $this->patch(route('practice.update'), practiceForm())->assertRedirect(route('login'));
});

test('the page shows the spec defaults, with ESV until a translation is chosen', function () {
    $this->get(route('practice.edit'))->assertInertia(fn (Assert $page) => $page
        ->component('settings/practice')
        ->has('translations', 2)
        ->where('settings.default_translation_id', $this->esv->id)
        ->where('settings.grading_mode', 'verbatim')
        ->where('settings.threshold', 85)
        ->where('settings.live_feedback', true)
        ->where('settings.auto_end_seconds', 2)
        ->where('settings.stall_seconds', 15)
        ->where('settings.new_per_day', 1)
        ->where('settings.review_pace', 'standard'));
});

test('a new account gets the same defaults from the database', function () {
    $this->post(route('logout'));

    $this->post(route('register.store'), [
        'name' => 'New Person',
        'email' => 'new@example.com',
        'password' => 'correct-horse-battery',
        'password_confirmation' => 'correct-horse-battery',
    ]);

    $user = User::where('email', 'new@example.com')->sole();

    expect($user->threshold)->toBe(85)
        ->and($user->live_feedback)->toBeTrue()
        ->and($user->auto_end_seconds)->toBe(2)
        ->and($user->stall_seconds)->toBe(15)
        ->and($user->new_per_day)->toBe(1)
        ->and($user->review_pace)->toBe(ReviewPace::Standard)
        ->and($user->default_translation_id)->toBeNull();
});

test('settings can be saved', function () {
    $this->patch(route('practice.update'), practiceForm())
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('practice.edit'));

    $user = $this->user->fresh();

    expect($user->default_translation_id)->toBe($this->esv->id)
        ->and($user->grading_mode)->toBe(GradingMode::Meaning)
        ->and($user->threshold)->toBe(90)
        ->and($user->live_feedback)->toBeTrue()
        ->and($user->auto_end_seconds)->toBe(3)
        ->and($user->stall_seconds)->toBe(30)
        ->and($user->new_per_day)->toBe(3)
        ->and($user->review_pace)->toBe(ReviewPace::Often);
});

test('an unticked live feedback box turns it off', function () {
    $form = practiceForm();
    unset($form['live_feedback']);

    $this->patch(route('practice.update'), $form)->assertSessionHasNoErrors();

    expect($this->user->fresh()->live_feedback)->toBeFalse();
});

test('values outside their range are rejected', function (string $field, mixed $value) {
    $this->patch(route('practice.update'), practiceForm([$field => $value]))->assertSessionHasErrors($field);
})->with([
    'threshold too low' => ['threshold', 49],
    'threshold too high' => ['threshold', 101],
    'auto-end too short' => ['auto_end_seconds', 0],
    'auto-end too long' => ['auto_end_seconds', 6],
    'stall too short' => ['stall_seconds', 9],
    'stall too long' => ['stall_seconds', 61],
    'threshold missing' => ['threshold', null],
    'unknown translation' => ['default_translation_id', 999],
    'unknown grading mode' => ['grading_mode', 'standard'],
    'too many new a day' => ['new_per_day', 6],
    'negative new a day' => ['new_per_day', -1],
    'unknown review pace' => ['review_pace', 'rarely'],
]);

test('the range limits themselves are accepted', function () {
    $this->patch(route('practice.update'), practiceForm(['threshold' => 50, 'auto_end_seconds' => 1, 'stall_seconds' => 60]))->assertSessionHasNoErrors();
    $this->patch(route('practice.update'), practiceForm(['threshold' => 100, 'auto_end_seconds' => 5, 'stall_seconds' => 10]))->assertSessionHasNoErrors();
});

test('usage today is shown', function () {
    TranscriptionUsage::create(['user_id' => $this->user->id, 'practiced_on' => $this->user->today()->date, 'seconds' => 600]);

    $this->get(route('practice.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('usage.used_seconds', 600)
        ->where('usage.allowance_seconds', 3600)
        ->where('usage.exhausted', false));
});

test('adding scripture offers the chosen translation first', function () {
    $this->get(route('library.add'))->assertInertia(fn (Assert $page) => $page->where('default_translation_id', $this->esv->id));

    $this->user->update(['default_translation_id' => $this->kjv->id]);

    $this->get(route('library.add'))->assertInertia(fn (Assert $page) => $page->where('default_translation_id', $this->kjv->id));
});

test('KJV is offered first while ESV is off', function () {
    config(['services.esv.enabled' => false]);

    $this->get(route('library.add'))->assertInertia(fn (Assert $page) => $page->where('default_translation_id', $this->kjv->id));
});

test('removing a translation clears it as the default', function () {
    $this->user->update(['default_translation_id' => $this->esv->id]);

    $this->esv->delete();

    expect($this->user->fresh()->default_translation_id)->toBeNull()
        ->and($this->user->fresh()->defaultTranslation()?->id)->toBe($this->kjv->id);
});

test('the recitation screen gets the live feedback and timing settings', function () {
    $this->user->update(['live_feedback' => false, 'auto_end_seconds' => 4, 'stall_seconds' => 45]);
    $unit = Unit::factory()->scripture(Book::John, 3, 16, $this->kjv)->for($this->user)->create();

    $this->get(route('recitations.create', ['units' => [$unit->id]]))->assertInertia(fn (Assert $page) => $page
        ->where('preferences.live_feedback', false)
        ->where('preferences.auto_end_seconds', 4)
        ->where('preferences.stall_seconds', 45));
});

test('a saved passing score grades the next recitation', function () {
    $this->patch(route('practice.update'), practiceForm(['threshold' => 80]));
    $document = Document::factory()->for($this->user)->create();
    $section = Section::factory()->for($document)->create();
    $unit = Unit::factory()->for($section)->for($this->user)->create(['recitation_text' => 'For God so loved the world']);

    $this->postJson(route('recitations.store'), ['unit_ids' => [$unit->id]])
        ->assertCreated()
        ->assertJsonMissingPath('strictness')
        ->assertJsonPath('threshold', 80);

    $this->get(route('recitations.create', ['units' => [$unit->id]]))
        ->assertInertia(fn (Assert $page) => $page->where('threshold', 80));
});

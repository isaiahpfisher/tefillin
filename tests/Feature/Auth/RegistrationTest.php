<?php

use App\Enums\Strictness;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('new users can register', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('registration stores the time zone detected by the browser', function () {
    $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'timezone' => 'America/Chicago',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    expect(User::sole()->timezone)->toBe('America/Chicago');
});

test('registration falls back to UTC when the detected time zone is missing or unknown', function (?string $timezone) {
    $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'timezone' => $timezone,
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    expect(User::sole()->timezone)->toBe('UTC');
})->with(['missing' => null, 'unknown' => 'Etc/Unknown']);

test('new users can use the app immediately, without verifying their email', function () {
    $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->get(route('dashboard'))->assertOk();
});

test('new users start with the configured strictness', function (string $configured, Strictness $expected) {
    config(['tefillin.default_strictness' => $configured]);

    $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    expect(User::sole()->strictness)->toBe($expected);
})->with([
    'word for word by default' => ['standard', Strictness::Standard],
    'meaning' => ['meaning', Strictness::Meaning],
    'an unknown value falls back to standard' => ['paraphrase', Strictness::Standard],
]);

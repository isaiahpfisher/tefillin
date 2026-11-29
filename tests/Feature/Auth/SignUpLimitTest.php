<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('sign-ups from one address are limited, and signing in is not affected', function () {
    foreach (range(1, 20) as $ignored) {
        $this->post(route('register.store'), [])->assertSessionHasErrors('name');
    }

    $this->post(route('register.store'), [])
        ->assertSessionHasErrors(['email' => 'Too many sign-up attempts from your network. Try again in an hour.'])
        ->assertSessionDoesntHaveErrors('name');

    $this->get(route('login'))->assertOk();
});

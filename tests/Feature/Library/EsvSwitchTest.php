<?php

use App\Enums\TextSource;
use App\Models\Collection;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['services.esv.enabled' => false, 'services.esv.driver' => 'fake']);

    $this->kjv = Translation::factory()->create(['code' => 'KJV', 'source' => TextSource::Local]);
    $this->esv = Translation::esv();
    $this->user = User::factory()->create(['default_translation_id' => $this->esv->id]);
    $this->actingAs($this->user);
});

test('ESV is not offered while it is off', function (string $route) {
    $this->get(route($route))->assertInertia(fn (Assert $page) => $page
        ->has('translations', 1)
        ->where('translations.0.code', 'KJV')
        ->where('fakeServices', fn ($services) => ! collect($services)->contains('esv')));
})->with(['library.index', 'library.browse', 'practice.edit']);

test('another translation is the default while ESV is off', function () {
    expect($this->user->defaultTranslation()?->code)->toBe('KJV');
});

test('ESV is refused while it is off', function () {
    $collection = Collection::factory()->for($this->user)->create();
    $add = ['references' => 'John 3:16', 'translation_id' => $this->esv->id];

    $this->post(route('library.store'), $add)->assertSessionHasErrors('translation_id');
    $this->post(route('collections.add-scripture', $collection), $add)->assertSessionHasErrors('translation_id');
    $this->post(route('library.add-ranges'), [
        'translation_id' => $this->esv->id,
        'ranges' => [['book' => 43, 'chapter' => 3, 'from' => 16, 'to' => 16]],
    ])->assertSessionHasErrors('translation_id');

    expect(Unit::count())->toBe(0);
});

test('ESV is offered once it is on', function () {
    config(['services.esv.enabled' => true]);

    $this->get(route('library.index'))->assertInertia(fn (Assert $page) => $page
        ->has('translations', 2)
        ->where('default_translation_id', $this->esv->id));
});

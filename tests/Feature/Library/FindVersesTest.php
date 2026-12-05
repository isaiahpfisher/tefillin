<?php

use App\Bible\Book;
use App\Finding\FakeVerseFinder;
use App\Finding\VerseFinder;
use App\Models\Translation;
use App\Models\User;
use App\Models\Verse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->kjv = Translation::factory()->create(['code' => 'KJV']);

    foreach (range(10, 18) as $verse) {
        Verse::forceCreate(['translation_id' => $this->kjv->id, 'book' => Book::Ephesians, 'chapter' => 6, 'verse' => $verse, 'text' => "Ephesians six {$verse}."]);
    }
});

test('a description in the reference box goes to a search', function () {
    $this->post(route('library.store'), ['references' => '  armor of   God ', 'translation_id' => $this->kjv->id])
        ->assertRedirect(route('library.add', ['find' => 'armor of God', 'translation' => $this->kjv->id]));

    expect($this->user->units()->count())->toBe(0);
});

test('a reference with a mistake in its numbers still gets the parser’s error', function () {
    $this->post(route('library.store'), ['references' => 'Romans 99', 'translation_id' => $this->kjv->id])
        ->assertSessionHasErrors(['references' => '“Romans 99”: Romans has 16 chapters.']);
});

test('without Claude, a description gets the parser’s error', function () {
    config(['services.claude.driver' => 'cohere', 'services.cohere.key' => 'test']);
    app()->forgetInstance(VerseFinder::class);

    $this->post(route('library.store'), ['references' => 'armor of God', 'translation_id' => $this->kjv->id])
        ->assertSessionHasErrors(['references' => '“armor of God”: Unknown book “armor of God”.']);
});

test('the search page shows what was typed, then the passages with their text', function () {
    $this->get(route('library.add', ['find' => 'armor of God', 'translation' => $this->kjv->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('library/add')
            ->where('references', 'armor of God')
            ->where('default_translation_id', $this->kjv->id)
            ->where('find', ['request' => 'armor of God', 'translation' => ['id' => $this->kjv->id, 'code' => 'KJV', 'is_esv' => false]])
            ->missing('found')
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('found.status', 'found')
                ->where('found.passages.0.label', 'Ephesians 6:10–18')
                ->where('found.passages.0.verses.0.text', 'Ephesians six 10.')
                // 2 Corinthians 10 isn't seeded here, so its text is missing.
                ->where('found.passages.1.label', '2 Corinthians 10:3–5')
                ->where('found.passages.1.verses', null)));
});

test('the add page without a search has none', function () {
    $this->get(route('library.add'))->assertInertia(fn (Assert $page) => $page
        ->where('find', null)
        ->where('found', null));
});

test('ticked passages are added through the browse endpoint', function () {
    $this->post(route('library.add-ranges'), [
        'translation_id' => $this->kjv->id,
        'ranges' => [['book' => Book::Ephesians->value, 'chapter' => 6, 'from' => 10, 'to' => 18]],
    ])->assertRedirect(route('library.chapter', ['KJV', Book::Ephesians->value, 6]));

    expect($this->user->units()->count())->toBe(9);
});

test('a search by a guest is refused', function () {
    auth()->logout();

    $this->get(route('library.add', ['find' => 'armor of God']))->assertRedirect(route('login'));
    expect(app(VerseFinder::class))->toBeInstanceOf(FakeVerseFinder::class)
        ->and(app(VerseFinder::class)->calls)->toBe([]);
});

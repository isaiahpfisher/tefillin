<?php

use App\Bible\Book;
use App\Enums\TextSource;
use App\Learning\FakeMemoryAidWriter;
use App\Learning\MemoryAidFailed;
use App\Learning\MemoryAidWriter;
use App\Models\Attempt;
use App\Models\Document;
use App\Models\MemoryAid;
use App\Models\RecitationSession;
use App\Models\ReviewState;
use App\Models\Section;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use App\Models\Verse;
use App\Services\Esv\EsvClient;
use App\Services\Esv\EsvRequestFailed;
use App\Services\Esv\FakeEsvClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

const LEARN_JOHN_3_16 = 'For God so loved the world, that he gave his only begotten Son, that whosoever believeth in him should not perish, but have everlasting life.';

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->writer = app(MemoryAidWriter::class);
    $this->kjv = Translation::factory()->create(['code' => 'KJV', 'name' => 'King James Version']);

    Verse::forceCreate(['translation_id' => $this->kjv->id, 'book' => Book::John, 'chapter' => 3, 'verse' => 16, 'text' => LEARN_JOHN_3_16]);
    $this->verse = Unit::factory()->scripture(Book::John, 3, 16, $this->kjv)->for($this->user)->create();

    $this->document = Document::factory()->for($this->user)->create(['title' => 'My Catechism']);
    $this->section = Section::factory()->for($this->document)->create(['title' => 'Part one']);
    $this->card = Unit::factory()->for($this->section)->for($this->user)->create(['position' => 1, 'prompt' => 'What is the chief end of man?', 'recitation_text' => 'To glorify God and enjoy him forever.']);
});

function learn(array $units)
{
    return test()->get(route('learn.show', ['units' => $units]));
}

test('guests are redirected to log in', function () {
    auth()->logout();

    learn([$this->verse->id])->assertRedirect(route('login'));
    $this->postJson(route('learn.stream'))->assertUnauthorized();
});

test('the page shows the text to learn, and nothing is recorded or scheduled', function () {
    learn([$this->verse->id])->assertInertia(fn (Assert $page) => $page
        ->component('learn/learn')
        ->where('title', 'John 3:16')
        ->where('units.0.id', $this->verse->id)
        ->where('units.0.label', 'John 3:16')
        ->where('units.0.prompt', null)
        ->where('units.0.text', LEARN_JOHN_3_16)
        ->where('text_available', true)
        ->where('is_scripture', true)
        ->where('is_esv', false)
        ->where('translation', 'KJV')
        ->where('unit_ids', [$this->verse->id])
        ->where('back.url', route('library.chapter', ['KJV', Book::John->value, 3]))
        ->missing('memory_aids'));

    expect(RecitationSession::count())->toBe(0)
        ->and(Attempt::count())->toBe(0)
        ->and(ReviewState::count())->toBe(0);
});

test('a card shows its question as the prompt', function () {
    learn([$this->card->id])->assertInertia(fn (Assert $page) => $page
        ->where('units.0.label', 'What is the chief end of man?')
        ->where('units.0.prompt', 'What is the chief end of man?')
        ->where('units.0.text', 'To glorify God and enjoy him forever.')
        ->where('source', 'My Catechism')
        ->where('back.url', route('documents.show', $this->document)));
});

test('only your own units, from one chapter or section, can be learned', function () {
    $other = Unit::factory()->scripture(Book::John, 3, 17, $this->kjv)->for(User::factory())->create();

    learn([$other->id])->assertNotFound();
    learn([$this->verse->id, $this->card->id])->assertNotFound();
    learn([])->assertNotFound();
});

test('an ESV text shows the notice', function () {
    $document = Document::factory()->for($this->user)->create(['title' => 'Psalm 1 (ESV)']);
    $section = Section::factory()->for($document)->create();
    $unit = Unit::factory()->for($section)->for($this->user)->create(['position' => 1, 'prompt' => 'Psalm 1:1', 'recitation_text' => 'Blessed is the man']);

    learn([$unit->id])->assertInertia(fn (Assert $page) => $page->where('is_esv', true));
});

test('if the text can’t be loaded the page still opens, without it', function () {
    $esv = Translation::factory()->create(['code' => 'ESV', 'source' => TextSource::Esv]);
    $unit = Unit::factory()->scripture(Book::John, 3, 16, $esv)->for($this->user)->create();

    $this->mock(EsvClient::class)->shouldReceive('verses')->andThrow(new EsvRequestFailed('down'));

    learn([$unit->id])->assertInertia(fn (Assert $page) => $page
        ->where('text_available', false)
        ->where('units.0.text', null)
        ->where('is_esv', true)
        ->loadDeferredProps(fn (Assert $reload) => $reload->where('memory_aids', [])));

    expect($this->writer->calls)->toBe([]);
});

test('memory aids load after the page, and are kept for next time', function () {
    learn([$this->verse->id])->assertInertia(fn (Assert $page) => $page
        ->loadDeferredProps(fn (Assert $reload) => $reload
            ->has("memory_aids.{$this->verse->id}.shape")
            ->has("memory_aids.{$this->verse->id}.picture")
            ->has("memory_aids.{$this->verse->id}.watch")));

    expect($this->writer->calls)->toBe([[['label' => 'John 3:16 (KJV)', 'text' => LEARN_JOHN_3_16]]])
        ->and(MemoryAid::where('unit_id', $this->verse->id)->exists())->toBeTrue();

    learn([$this->verse->id])->assertInertia(fn (Assert $page) => $page
        ->loadDeferredProps(fn (Assert $reload) => $reload->has("memory_aids.{$this->verse->id}.shape")));

    expect($this->writer->calls)->toHaveCount(1);
});

test('an edited card gets a new memory aid', function () {
    $aid = ['shape' => 'Two parts.', 'picture' => 'A crown.', 'watch' => []];
    $this->writer->push([$aid]);
    learn([$this->card->id])->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn () => null));

    $this->card->update(['recitation_text' => 'To glorify God, and to enjoy him for ever.']);
    $this->writer->push([['shape' => 'Still two parts.', 'picture' => 'A crown.', 'watch' => []]]);

    learn([$this->card->id])->assertInertia(fn (Assert $page) => $page
        ->loadDeferredProps(fn (Assert $reload) => $reload->where("memory_aids.{$this->card->id}.shape", 'Still two parts.')));

    expect($this->writer->calls)->toHaveCount(2)
        ->and(MemoryAid::where('unit_id', $this->card->id)->sole()->aid['shape'])->toBe('Still two parts.');
});

test('an aid for ESV API text is shown but never stored', function () {
    $esv = Translation::factory()->create(['code' => 'ESV', 'source' => TextSource::Esv]);
    $unit = Unit::factory()->scripture(Book::John, 3, 16, $esv)->for($this->user)->create();
    $this->app->instance(EsvClient::class, new FakeEsvClient);

    learn([$unit->id])->assertInertia(fn (Assert $page) => $page
        ->loadDeferredProps(fn (Assert $reload) => $reload->has("memory_aids.{$unit->id}.shape")));

    expect(MemoryAid::count())->toBe(0);
});

test('learning goes on without an aid if Claude fails', function () {
    $this->writer->push(new MemoryAidFailed('Claude is down.'));

    learn([$this->verse->id])->assertInertia(fn (Assert $page) => $page
        ->where('units.0.text', LEARN_JOHN_3_16)
        ->loadDeferredProps(fn (Assert $reload) => $reload->where("memory_aids.{$this->verse->id}", null)));

    expect(MemoryAid::count())->toBe(0);
});

test('the writer is the fake in tests', function () {
    expect($this->writer)->toBeInstanceOf(FakeMemoryAidWriter::class);
});

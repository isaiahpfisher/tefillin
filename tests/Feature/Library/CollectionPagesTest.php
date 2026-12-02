<?php

use App\Enums\Strictness;
use App\Library\AddBuiltInText;
use App\Library\BuiltInText;
use App\Library\CollectionItems;
use App\Models\Collection;
use App\Models\Document;
use App\Models\Passage;
use App\Models\Section;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use App\Services\Transcription\FakeTranscriber;
use App\Services\Transcription\Transcriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create(['strictness' => Strictness::Verbatim, 'threshold' => 90]);
    $this->kjv = Translation::factory()->create(['code' => 'KJV']);
    $this->actingAs($this->user);
    $this->app->instance(Transcriber::class, new FakeTranscriber);

    $this->collection = Collection::factory()->for($this->user)->create(['name' => 'Favorites', 'strictness' => Strictness::Standard, 'threshold' => 80]);
});

function collectionProps(Collection $collection): array
{
    return test()->get(route('collections.show', $collection))->assertOk()->viewData('page')['props'];
}

function addToCollection(Collection $collection, string $references)
{
    return test()->post(route('collections.add-scripture', $collection), ['references' => $references, 'translation_id' => test()->kjv->id]);
}

function customDocument(User $user): array
{
    $document = Document::factory()->for($user)->create(['title' => 'Catechism']);
    $section = Section::factory()->for($document)->create(['title' => 'Part one']);
    $unit = Unit::factory()->for($section)->for($user)->create(['position' => 1, 'prompt' => 'A question?', 'recitation_text' => 'An answer here']);

    return [$document, $section, $unit];
}

test('guests are redirected to log in', function () {
    auth()->logout();

    $this->get(route('collections.show', $this->collection))->assertRedirect(route('login'));
    $this->post(route('collections.store'), ['name' => 'x'])->assertRedirect(route('login'));
});

test('a new collection starts with the user\'s default settings', function () {
    $this->post(route('collections.store'), ['name' => 'Sermon on the Mount'])->assertRedirect();

    $collection = Collection::where('name', 'Sermon on the Mount')->sole();

    expect($collection->user_id)->toBe($this->user->id)
        ->and($collection->strictness)->toBe(Strictness::Verbatim)
        ->and($collection->threshold)->toBe(90);
});

test('a collection needs a name', function () {
    $this->post(route('collections.store'), ['name' => ''])->assertSessionHasErrors('name');
});

test('the library lists collections with their item counts', function () {
    addToCollection($this->collection, 'Ps 23; John 3:16');

    $this->get(route('library.index'))->assertInertia(fn (Assert $page) => $page
        ->where('collections.0.name', 'Favorites')
        ->where('collections.0.items', 2)
        ->where('collections.0.threshold', 80));
});

test('typed references add passages and lone verses, and join the library', function () {
    addToCollection($this->collection, 'Ps 23; John 3:16')->assertSessionHasNoErrors();

    $items = collectionProps($this->collection)['items'];

    expect($items)->toHaveCount(2)
        ->and($items[0]['type'])->toBe('passage')
        ->and($items[0]['label'])->toBe('Psalm 23')
        ->and($items[0]['detail'])->toBe('KJV · 6 verses')
        ->and($items[1]['type'])->toBe('unit')
        ->and($items[1]['label'])->toBe('John 3:16')
        ->and(Unit::where('user_id', $this->user->id)->count())->toBe(7);
});

test('items keep the order they were added in, and adding one twice changes nothing', function () {
    addToCollection($this->collection, 'John 3:16');
    addToCollection($this->collection, 'Ps 23');
    addToCollection($this->collection, 'John 3:16');
    addToCollection($this->collection, 'Rom 8:1');

    expect(array_column(collectionProps($this->collection)['items'], 'label'))
        ->toBe(['John 3:16', 'Psalm 23', 'Romans 8:1']);
});

test('a bad reference is reported and adds nothing', function () {
    addToCollection($this->collection, 'Hezekiah 1:1')->assertSessionHasErrors('references');

    expect(collectionProps($this->collection)['items'])->toBe([]);
});

test('a custom text is listed by section and offered until it is added', function () {
    [$document, , $unit] = customDocument($this->user);

    expect(collectionProps($this->collection)['documents'])->toHaveCount(1);

    $this->post(route('collections.add-document', $this->collection), ['document_id' => $document->id])->assertSessionHasNoErrors();

    $props = collectionProps($this->collection);

    expect($props['documents'])->toHaveCount(0)
        ->and($props['items'][0]['label'])->toBe('Catechism')
        ->and($props['items'][0]['query'])->toBeNull()
        ->and($props['items'][0]['sections'][0]['label'])->toBe('Part one')
        ->and($props['items'][0]['sections'][0]['query'])->toBe(['units' => [$unit->id]]);
});

test('a collection links to the editor for a custom text, but not a built-in one', function () {
    [$document] = customDocument($this->user);
    $builtIn = app(AddBuiltInText::class)($this->user, BuiltInText::ApostlesCreed);
    app(CollectionItems::class)->add($this->collection, [$document, $builtIn]);

    $items = collectionProps($this->collection)['items'];

    expect(array_column($items, 'can_edit'))->toBe([true, false]);

    $this->get(route('documents.edit', $document))->assertOk();
    $this->get(route('documents.edit', $builtIn))->assertNotFound();
});

test('someone else\'s custom text can not be added', function () {
    [$document] = customDocument(User::factory()->create());

    $this->post(route('collections.add-document', $this->collection), ['document_id' => $document->id])->assertSessionHasErrors('document_id');
});

test('settings can be changed within the allowed range', function () {
    $this->patch(route('collections.update', $this->collection), ['name' => 'Renamed', 'strictness' => 'verbatim', 'threshold' => 100])->assertSessionHasNoErrors();

    $fresh = $this->collection->fresh();

    expect($fresh->name)->toBe('Renamed')
        ->and($fresh->strictness)->toBe(Strictness::Verbatim)
        ->and($fresh->threshold)->toBe(100);

    $this->patch(route('collections.update', $this->collection), ['name' => 'Renamed', 'strictness' => 'verbatim', 'threshold' => 49])->assertSessionHasErrors('threshold');
    $this->patch(route('collections.update', $this->collection), ['name' => 'Renamed', 'strictness' => 'paraphrase', 'threshold' => 90])->assertSessionHasErrors('strictness');
    $this->patch(route('collections.update', $this->collection), ['name' => '', 'strictness' => 'verbatim', 'threshold' => 90])->assertSessionHasErrors('name');
});

test('removing an item keeps it in the library', function () {
    addToCollection($this->collection, 'John 3:16');
    $unit = Unit::where('user_id', $this->user->id)->sole();

    $this->delete(route('collections.remove-item', [$this->collection, 'unit', $unit->id]))->assertRedirect();

    expect(collectionProps($this->collection)['items'])->toBe([])
        ->and($unit->fresh())->not->toBeNull();
});

test('deleting a collection keeps its items', function () {
    addToCollection($this->collection, 'Ps 23');

    $this->delete(route('collections.destroy', $this->collection))->assertRedirect(route('library.index'));

    expect(Collection::find($this->collection->id))->toBeNull()
        ->and(Unit::where('user_id', $this->user->id)->count())->toBe(6)
        ->and(Passage::where('user_id', $this->user->id)->count())->toBe(1);
});

test('collections belong to their owner', function () {
    $other = Collection::factory()->for(User::factory())->create();

    $this->get(route('collections.show', $other))->assertNotFound();
    $this->patch(route('collections.update', $other), ['name' => 'Mine', 'strictness' => 'standard', 'threshold' => 90])->assertNotFound();
    $this->delete(route('collections.destroy', $other))->assertNotFound();
    $this->post(route('collections.add-scripture', $other), ['references' => 'Ps 23', 'translation_id' => $this->kjv->id])->assertNotFound();
    $this->delete(route('collections.remove-item', [$other, 'unit', 1]))->assertNotFound();

    expect(Collection::find($other->id))->not->toBeNull();
});

test('reciting from a collection uses its settings, and reciting again keeps them', function () {
    [, , $unit] = customDocument($this->user);

    $this->get(route('recitations.create', ['units' => [$unit->id], 'collection' => $this->collection->id]))->assertInertia(fn (Assert $page) => $page
        ->where('target.unit_ids', [$unit->id])
        ->where('target.collection_id', $this->collection->id));

    $response = $this->postJson(route('recitations.store'), ['unit_ids' => [$unit->id], 'collection_id' => $this->collection->id])
        ->assertCreated()
        ->assertJsonPath('strictness', 'standard')
        ->assertJsonPath('threshold', 80);

    $id = $response->json('id');

    $this->post(route('recitations.finish', $id), ['audio' => UploadedFile::fake()->create('recitation.webm', 10, 'audio/webm')], ['Accept' => 'application/json'])->assertOk();

    $this->get(route('recitations.show', $id))->assertInertia(fn (Assert $page) => $page
        ->where('again.units', [$unit->id])
        ->where('again.collection', $this->collection->id));
});

test('the recitation page rejects someone else\'s collection', function () {
    [, , $unit] = customDocument($this->user);
    $other = Collection::factory()->for(User::factory())->create();

    $this->get(route('recitations.create', ['units' => [$unit->id], 'collection' => $other->id]))->assertNotFound();
});

test('deleting a collection leaves its finished recitations readable', function () {
    [, , $unit] = customDocument($this->user);

    $id = $this->postJson(route('recitations.store'), ['unit_ids' => [$unit->id], 'collection_id' => $this->collection->id])->json('id');
    $this->post(route('recitations.finish', $id), ['audio' => UploadedFile::fake()->create('recitation.webm', 10, 'audio/webm')], ['Accept' => 'application/json'])->assertOk();

    $this->collection->delete();

    $this->get(route('recitations.show', $id))->assertInertia(fn (Assert $page) => $page
        ->where('again', ['units' => [$unit->id]]));
});

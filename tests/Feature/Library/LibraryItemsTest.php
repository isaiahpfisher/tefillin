<?php

use App\Bible\Book;
use App\Enums\Grade;
use App\Enums\Strictness;
use App\Library\AddScripture;
use App\Models\Attempt;
use App\Models\Collection;
use App\Models\Document;
use App\Models\Passage;
use App\Models\RecitationSession;
use App\Models\ReviewState;
use App\Models\Section;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->kjv = Translation::factory()->create(['code' => 'KJV']);
    $this->actingAs($this->user);
});

function addRefs(string $references): void
{
    app(AddScripture::class)(test()->user, test()->kjv, $references);
}

function withHistory(Unit|Passage $item): void
{
    $item->reviewState()->save(new ReviewState([
        'user_id' => $item->user_id,
        'stability' => 1.0,
        'difficulty' => 5.0,
        'interval_days' => 1,
        'last_reviewed_on' => '2026-01-01',
        'due_on' => '2026-01-02',
        'reviews' => 1,
    ]));
    $item->attempts()->create([
        'user_id' => $item->user_id,
        'translation_id' => $item->translation_id,
        'strictness' => Strictness::Standard,
        'threshold' => 95,
        'accuracy' => 100.0,
        'grade' => Grade::Easy,
        'errors' => 0,
        'target_words' => 3,
        'word_diffs' => [],
        'practiced_on' => '2026-01-01',
    ]);
}

function customText(User $user): Document
{
    $document = Document::factory()->for($user)->create(['title' => 'Catechism']);
    $section = Section::factory()->for($document)->create();
    $first = Unit::factory()->for($section)->for($user)->create(['position' => 1, 'recitation_text' => 'one']);
    $second = Unit::factory()->for($section)->for($user)->create(['position' => 2, 'recitation_text' => 'two']);
    $passage = Passage::factory()->for($user)->create(['section_id' => $section->id, 'translation_id' => null, 'book' => null, 'chapter' => null, 'start_verse' => null, 'end_verse' => null]);
    $passage->units()->sync([$first->id => ['position' => 1], $second->id => ['position' => 2]]);

    return $document;
}

function archived(): array
{
    return test()->get(route('library.index'))->viewData('page')['props']['archived'];
}

test('guests can not change items', function () {
    addRefs('John 3:16');
    $unit = Unit::sole();
    auth()->logout();

    $this->post(route('library-items.archive', ['unit', $unit->id]))->assertRedirect(route('login'));
    $this->delete(route('library-items.destroy', ['unit', $unit->id]))->assertRedirect(route('login'));
});

test('items belong to their owner', function () {
    $other = User::factory()->create();
    app(AddScripture::class)($other, $this->kjv, 'John 3:16; Ps 23');
    $unit = Unit::where('verse', 16)->sole();
    $passage = Passage::sole();
    $document = customText($other);

    foreach ([['unit', $unit->id], ['passage', $passage->id], ['document', $document->id]] as $item) {
        $this->post(route('library-items.archive', $item))->assertNotFound();
        $this->post(route('library-items.restore', $item))->assertNotFound();
        $this->delete(route('library-items.destroy', $item))->assertNotFound();
    }

    expect(Unit::find($unit->id)->archived_at)->toBeNull();
});

test('archiving a verse hides it, keeps its history, and restoring brings it back', function () {
    addRefs('John 3:16; John 3:17');
    $unit = Unit::where('verse', 16)->sole();
    withHistory($unit);

    $this->post(route('library-items.archive', ['unit', $unit->id]))->assertRedirect();

    expect($unit->fresh()->archived_at)->not->toBeNull()
        ->and(Attempt::count())->toBe(1)
        ->and(ReviewState::count())->toBe(1)
        ->and(archived()[0])->toMatchArray(['type' => 'unit', 'label' => 'John 3:16', 'detail' => 'KJV']);

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('items', []));
    $this->get(route('recitations.create', ['units' => [$unit->id]]))->assertNotFound();
    $this->get(route('history.unit', $unit))->assertInertia(fn (Assert $page) => $page->where('archived', true));

    $this->post(route('library-items.restore', ['unit', $unit->id]))->assertRedirect();

    expect($unit->fresh()->archived_at)->toBeNull()->and(archived())->toBe([]);
});

test('a verse in a passage can not be archived or deleted alone', function () {
    addRefs('Ps 23');
    $unit = Unit::where('verse', 1)->sole();

    $this->post(route('library-items.archive', ['unit', $unit->id]))->assertRedirect();
    $this->delete(route('library-items.destroy', ['unit', $unit->id]))->assertRedirect();

    expect($unit->fresh())->not->toBeNull()->and($unit->fresh()->archived_at)->toBeNull();
});

test('the chapter page says which verses are in a passage', function () {
    addRefs('Ps 23:1-2; Ps 23:4');

    $this->get(route('library.chapter', ['KJV', Book::Psalms->value, 23]))->assertInertia(fn (Assert $page) => $page
        ->where('verses.0.in_passage', true)
        ->where('verses.2.in_passage', false));
});

test('archiving a passage takes its verses and restoring returns them', function () {
    addRefs('Ps 23');
    $passage = Passage::sole();

    $this->post(route('library-items.archive', ['passage', $passage->id]))->assertRedirect(route('library.index'));

    expect(Unit::active()->count())->toBe(0)
        ->and($passage->fresh()->archived_at)->not->toBeNull()
        ->and(archived())->toHaveCount(1)
        ->and(archived()[0]['label'])->toBe('Psalm 23');

    $this->post(route('library-items.restore', ['passage', $passage->id]));

    expect(Unit::active()->count())->toBe(6)->and($passage->fresh()->archived_at)->toBeNull();
});

test('archiving a passage leaves verses another active passage needs', function () {
    addRefs('Ps 23:1-3; Ps 23:3-5');
    $first = Passage::where('end_verse', 3)->sole();

    $this->post(route('library-items.archive', ['passage', $first->id]))->assertRedirect();

    expect(Unit::active()->orderBy('verse')->pluck('verse')->all())->toBe([3, 4, 5]);
});

test('adding an archived reference again restores it with its history', function () {
    addRefs('John 3:16');
    $unit = Unit::sole();
    withHistory($unit);
    $this->post(route('library-items.archive', ['unit', $unit->id]));

    addRefs('John 3:16');

    expect($unit->fresh()->archived_at)->toBeNull()->and(Attempt::count())->toBe(1);
});

test('the chapter page stays open until its last item goes', function () {
    addRefs('John 3:16; John 3:17');
    $units = Unit::orderBy('verse')->get();

    $this->from(route('library.chapter', ['KJV', Book::John->value, 3]))
        ->post(route('library-items.archive', ['unit', $units[0]->id]))
        ->assertRedirect(route('library.chapter', ['KJV', Book::John->value, 3]));

    $this->from(route('library.chapter', ['KJV', Book::John->value, 3]))
        ->post(route('library-items.archive', ['unit', $units[1]->id]))
        ->assertRedirect(route('library.index'));
});

test('deleting a verse removes its schedule, history, and collection places', function () {
    addRefs('John 3:16');
    $unit = Unit::sole();
    withHistory($unit);
    $collection = Collection::factory()->for($this->user)->create();
    $collection->units()->attach($unit->id);

    $this->delete(route('library-items.destroy', ['unit', $unit->id]))->assertRedirect();

    expect(Unit::count())->toBe(0)
        ->and(Attempt::count())->toBe(0)
        ->and(ReviewState::count())->toBe(0)
        ->and($collection->units()->count())->toBe(0);
});

test('deleting a passage takes only the verses nothing else needs', function () {
    addRefs('Ps 23:1-3; Ps 23:3-5');
    $first = Passage::where('end_verse', 3)->sole();

    $this->delete(route('library-items.destroy', ['passage', $first->id]))->assertRedirect();

    expect(Passage::count())->toBe(1)
        ->and(Unit::orderBy('verse')->pluck('verse')->all())->toBe([3, 4, 5]);
});

test('an archived passage still protects its verses from deletion', function () {
    addRefs('Ps 23:1-3; Ps 23:3-5');
    $first = Passage::where('end_verse', 3)->sole();
    $second = Passage::where('end_verse', 5)->sole();
    $this->post(route('library-items.archive', ['passage', $first->id]));

    $this->delete(route('library-items.destroy', ['passage', $second->id]));

    expect(Unit::orderBy('verse')->pluck('verse')->all())->toBe([1, 2, 3]);
});

test('deleting leaves no recitation that can not be opened', function () {
    addRefs('John 3:16; John 3:17');
    $gone = Unit::where('verse', 16)->sole();
    $kept = Unit::where('verse', 17)->sole();
    $affected = RecitationSession::create(['user_id' => $this->user->id, 'unit_ids' => [$gone->id], 'strictness' => Strictness::Standard, 'threshold' => 95, 'hinted' => []]);
    $unaffected = RecitationSession::create(['user_id' => $this->user->id, 'unit_ids' => [$kept->id], 'strictness' => Strictness::Standard, 'threshold' => 95, 'hinted' => []]);

    $this->delete(route('library-items.destroy', ['unit', $gone->id]));

    expect(RecitationSession::find($affected->id))->toBeNull()
        ->and(RecitationSession::find($unaffected->id))->not->toBeNull();
});

test('a custom text is archived and restored whole', function () {
    $document = customText($this->user);

    $this->post(route('library-items.archive', ['document', $document->id]))->assertRedirect(route('library.index'));

    expect(Unit::active()->count())->toBe(0)
        ->and(Passage::active()->count())->toBe(0)
        ->and(archived())->toHaveCount(1)
        ->and(archived()[0])->toMatchArray(['type' => 'document', 'label' => 'Catechism']);

    $this->get(route('library.index'))->assertInertia(fn (Assert $page) => $page->where('documents', []));
    $this->get(route('documents.show', $document))->assertNotFound();

    $this->post(route('library-items.restore', ['document', $document->id]));

    expect(Unit::active()->count())->toBe(2)->and(Passage::active()->count())->toBe(1);
    $this->get(route('documents.show', $document))->assertOk();
});

test('a custom text\'s own items can not be changed through these actions', function () {
    customText($this->user);

    $this->post(route('library-items.archive', ['unit', Unit::first()->id]))->assertNotFound();
    $this->delete(route('library-items.destroy', ['passage', Passage::sole()->id]))->assertNotFound();
});

test('deleting a custom text removes everything under it', function () {
    $document = customText($this->user);
    Unit::all()->each(fn (Unit $unit) => withHistory($unit));
    withHistory(Passage::sole());
    $collection = Collection::factory()->for($this->user)->create();
    $collection->documents()->attach($document->id);

    $this->delete(route('library-items.destroy', ['document', $document->id]))->assertRedirect(route('library.index'));

    expect(Document::count())->toBe(0)
        ->and(Unit::count())->toBe(0)
        ->and(Passage::count())->toBe(0)
        ->and(Attempt::count())->toBe(0)
        ->and(ReviewState::count())->toBe(0)
        ->and($collection->documents()->count())->toBe(0);
});

test('collections hide archived items and do not count them', function () {
    addRefs('John 3:16; John 3:17');
    $units = Unit::orderBy('verse')->get();
    $document = customText($this->user);
    $collection = Collection::factory()->for($this->user)->create();
    $collection->units()->attach($units->pluck('id'));
    $collection->documents()->attach($document->id);

    $this->post(route('library-items.archive', ['unit', $units[0]->id]));
    $this->post(route('library-items.archive', ['document', $document->id]));

    $this->get(route('collections.show', $collection))->assertInertia(fn (Assert $page) => $page
        ->has('items', 1)
        ->where('items.0.label', 'John 3:17')
        ->where('documents', []));
    $this->get(route('library.index'))->assertInertia(fn (Assert $page) => $page->where('collections.0.items', 1));

    $this->post(route('collections.add-document', $collection), ['document_id' => $document->id])->assertSessionHasErrors('document_id');
});

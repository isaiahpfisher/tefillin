<?php

use App\Enums\Grade;
use App\Models\Attempt;
use App\Models\Document;
use App\Models\RecitationSession;
use App\Models\ReviewState;
use App\Models\Section;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

function storeDocument(array $sections, string $title = 'Catechism')
{
    return test()->post(route('documents.store'), ['title' => $title, 'sections' => $sections]);
}

function textUnit(string $text = 'To glorify God', ?string $prompt = null): array
{
    return ['prompt' => $prompt, 'recitation_text' => $text];
}

test('guests are redirected to log in', function () {
    auth()->logout();

    $this->get(route('documents.create'))->assertRedirect(route('login'));
    $this->post(route('documents.split'))->assertRedirect(route('login'));
    $this->post(route('documents.store'))->assertRedirect(route('login'));
});

test('splitting returns a proposal and saves nothing', function () {
    $this->postJson(route('documents.split'), ['text' => "Q. Why?\nA. Because."])
        ->assertOk()
        ->assertJsonPath('sections.0.units.0.prompt', 'Why?')
        ->assertJsonPath('sections.0.units.0.recitation_text', 'Because.');

    expect(Document::count())->toBe(0);
});

test('splitting requires text', function () {
    $this->postJson(route('documents.split'), ['text' => ''])->assertJsonValidationErrors('text');
});

test('saving creates the document, its sections, and its units in order', function () {
    storeDocument([
        ['title' => 'Part One', 'units' => [textUnit('First', 'Q1'), textUnit('Second')]],
        ['title' => null, 'units' => [textUnit('Third')]],
    ])->assertInertiaFlash('toast.message', 'Added to your library.');

    $document = Document::sole();
    $sections = $document->sections;

    expect($document->user_id)->toBe($this->user->id)
        ->and($sections->pluck('title')->all())->toBe(['Part One', null])
        ->and($sections->pluck('position')->all())->toBe([1, 2])
        ->and($sections[0]->units->pluck('recitation_text')->all())->toBe(['First', 'Second'])
        ->and($sections[0]->units->pluck('position')->all())->toBe([1, 2])
        ->and($sections[0]->units[0]->prompt)->toBe('Q1')
        ->and($sections[0]->units[0]->user_id)->toBe($this->user->id)
        ->and($sections[0]->units[0]->translation_id)->toBeNull()
        ->and(ReviewState::count())->toBe(0);
});

test('saving opens the new text', function () {
    storeDocument([['units' => [textUnit()]]])->assertRedirect(route('documents.show', Document::sole()));
});

test('invalid input comes back as field errors and saves nothing', function (array $sections, string $title, string $error) {
    storeDocument($sections, $title)->assertSessionHasErrors($error);

    expect(Document::count())->toBe(0)->and(Unit::count())->toBe(0);
})->with([
    'no title' => [[['units' => [['recitation_text' => 'Words']]]], '', 'title'],
    'no sections' => [[], 'Title', 'sections'],
    'empty section' => [[['units' => []]], 'Title', 'sections.0.units'],
    'blank text' => [[['units' => [['recitation_text' => '  ']]]], 'Title', 'sections.0.units.0.recitation_text'],
    'no words to grade' => [[['units' => [['recitation_text' => 'Good words'], ['recitation_text' => '— …']]]], 'Title', 'sections.0.units.1.recitation_text'],
]);

test('the document page shows its text, numbered through, with schedule and last scores', function () {
    $document = savedText();
    $first = Unit::where('prompt', 'Q1')->sole();
    schedule($first);

    $this->get(route('documents.show', $document))->assertInertia(fn (Assert $page) => $page
        ->component('documents/show')
        ->where('id', $document->id)
        ->where('title', 'Catechism')
        ->where('is_esv', false)
        ->where('threshold', $this->user->threshold)
        ->where('progress', ['items' => 3, 'new' => 2, 'learning' => 1, 'memorized' => 0, 'due' => 1])
        ->has('sections', 2)
        ->where('sections.0.title', 'Part One')
        ->where('sections.0.progress.items', 2)
        ->where('sections.0.units.0.id', $first->id)
        ->where('sections.0.units.0.number', 1)
        ->where('sections.0.units.1.number', 2)
        ->where('sections.1.units.0.number', 3)
        ->where('sections.0.units.0.prompt', 'Q1')
        ->where('sections.0.units.0.text', 'To glorify God')
        ->where('sections.0.units.0.status', 'learning')
        ->where('sections.0.units.0.due_on', '2026-01-11')
        ->where('sections.0.units.0.is_due', true)
        ->where('sections.0.units.0.last_score', 100)
        ->where('sections.0.units.1.status', 'new')
        ->where('sections.0.units.1.due_on', null)
        ->where('sections.0.units.1.is_due', false)
        ->where('sections.0.units.1.last_score', null)
        ->where('sections.1.title', 'Part Two'));
});

test('another user cannot open a document', function () {
    $document = Document::factory()->create();

    $this->get(route('documents.show', $document))->assertNotFound();
});

test('documents appear in the library for their owner only, with a count', function () {
    storeDocument([['units' => [textUnit('First'), textUnit('Second')]], ['units' => [textUnit('Third')]]]);
    Document::factory()->create();

    $this->get(route('library.index'))->assertInertia(fn (Assert $page) => $page
        ->has('texts', 1)
        ->where('texts.0', [
            'id' => Document::where('user_id', $this->user->id)->value('id'),
            'title' => 'Catechism',
            'sections' => 2,
            'items' => 3,
            'new' => 3,
            'learning' => 0,
            'memorized' => 0,
            'due' => 0,
        ]));
});

test('cards retired by an edit are left out of the count and the page', function () {
    storeDocument([['units' => [textUnit('First'), textUnit('Second')]]]);
    Unit::where('recitation_text', 'Second')->update(['archived_at' => now()]);

    $this->get(route('library.index'))->assertInertia(fn (Assert $page) => $page->where('texts.0.items', 1));
    $this->get(route('documents.show', Document::sole()))->assertInertia(fn (Assert $page) => $page->has('sections.0.units', 1));
});

function savedText(): Document
{
    storeDocument([
        ['title' => 'Part One', 'units' => [textUnit('To glorify God', 'Q1'), textUnit('The word of God', 'Q2')]],
        ['title' => 'Part Two', 'units' => [textUnit('Third answer', 'Q3')]],
    ]);

    return Document::sole();
}

function schedule(Unit $unit): void
{
    $unit->reviewState()->save(new ReviewState([
        'user_id' => $unit->user_id,
        'stability' => 1.0,
        'difficulty' => 5.0,
        'interval_days' => 10,
        'last_reviewed_on' => '2026-01-01',
        'due_on' => '2026-01-11',
        'reviews' => 1,
    ]));
    $unit->attempts()->create([
        'user_id' => $unit->user_id,
        'threshold' => 85,
        'accuracy' => 100.0,
        'grade' => Grade::Easy,
        'transcript' => $unit->recitation_text,
        'target_text' => $unit->recitation_text,
        'summary' => 'Word for word.',
        'notes' => [],
        'hinted' => [],
        'practiced_on' => '2026-01-01',
    ]);
}

/**
 * The form as the edit page sends it when nothing has changed.
 */
function editForm(Document $document): array
{
    return ['title' => $document->title, 'sections' => $document->sections()->with('units')->get()->map(fn (Section $section) => [
        'id' => $section->id,
        'title' => $section->title,
        'units' => $section->units->map(fn (Unit $unit) => ['id' => $unit->id, 'prompt' => $unit->prompt, 'recitation_text' => $unit->recitation_text])->all(),
    ])->all()];
}

function saveEdit(Document $document, array $form)
{
    return test()->patch(route('documents.update', $document), $form);
}

test('the edit page shows what is saved and which items have a schedule', function () {
    $document = savedText();
    $unit = Unit::where('prompt', 'Q1')->sole();
    schedule($unit);

    $this->get(route('documents.edit', $document))->assertInertia(fn (Assert $page) => $page
        ->component('documents/edit')
        ->where('title', 'Catechism')
        ->where('sections.0.title', 'Part One')
        ->where('sections.0.units.0.id', $unit->id)
        ->where('sections.0.units.0.recitation_text', 'To glorify God')
        ->where('sections.0.units.0.number', 1)
        ->where('sections.0.units.0.scheduled', true)
        ->where('sections.0.units.1.number', 2)
        ->where('sections.0.units.1.scheduled', false));
});

test('a text belongs to its owner: others can not open, edit or delete it', function () {
    $other = Document::factory()->for(User::factory())->create();

    $this->get(route('documents.edit', $other))->assertNotFound();
    saveEdit($other, ['title' => 'x', 'sections' => [['units' => [textUnit()]]]])->assertNotFound();
    $this->delete(route('documents.destroy', $other))->assertNotFound();

    expect($other->fresh())->not->toBeNull();
});

test('an edited item keeps its history and schedule, and past attempts keep their text', function () {
    $document = savedText();
    $unit = Unit::where('prompt', 'Q1')->sole();
    schedule($unit);

    $form = editForm($document);
    $form['title'] = 'Shorter Catechism';
    $form['sections'][0]['title'] = 'First part';
    $form['sections'][0]['units'][0]['prompt'] = 'What is the chief end?';
    $form['sections'][0]['units'][0]['recitation_text'] = 'To glorify God and enjoy him';

    saveEdit($document, $form)->assertSessionHasNoErrors()->assertRedirect(route('documents.show', $document));

    $fresh = $unit->fresh();

    expect($document->fresh()->title)->toBe('Shorter Catechism')
        ->and($fresh->section->title)->toBe('First part')
        ->and($fresh->prompt)->toBe('What is the chief end?')
        ->and($fresh->recitation_text)->toBe('To glorify God and enjoy him')
        ->and($fresh->reviewState->due_on)->toBe('2026-01-11')
        ->and($fresh->attempts()->sole()->target_text)->toBe('To glorify God');
});

test('reset schedule clears the schedule but keeps past recitations', function () {
    $document = savedText();
    $unit = Unit::where('prompt', 'Q1')->sole();
    schedule($unit);

    $form = editForm($document);
    $form['sections'][0]['units'][0]['recitation_text'] = 'Something quite different';
    $form['sections'][0]['units'][0]['reset_schedule'] = true;

    saveEdit($document, $form)->assertSessionHasNoErrors();

    expect($unit->fresh()->reviewState)->toBeNull()
        ->and($unit->attempts()->count())->toBe(1);
});

test('a split or merged item is new, and the practiced original is kept out of sight', function () {
    $document = savedText();
    $first = Unit::where('prompt', 'Q1')->sole();
    $second = Unit::where('prompt', 'Q2')->sole();
    schedule($first);

    $form = editForm($document);
    $form['sections'][0]['units'] = [
        ['id' => null, 'prompt' => 'Q1', 'recitation_text' => 'To glorify God The word of God'],
    ];

    saveEdit($document, $form)->assertSessionHasNoErrors();

    $merged = Unit::where('recitation_text', 'To glorify God The word of God')->sole();

    expect($merged->id)->not->toBe($first->id)
        ->and($merged->reviewState)->toBeNull()
        ->and($merged->attempts()->count())->toBe(0)
        ->and($first->fresh()->archived_at)->not->toBeNull()
        ->and($first->attempts()->count())->toBe(1)
        ->and(Unit::find($second->id))->toBeNull();

    $this->get(route('documents.show', $document))->assertInertia(fn (Assert $page) => $page
        ->has('sections.0.units', 1)
        ->where('sections.0.units.0.id', $merged->id));
});

test('items can be reordered and added, and positions stay consecutive', function () {
    $document = savedText();
    $form = editForm($document);
    $units = $form['sections'][0]['units'];
    $form['sections'][0]['units'] = [$units[1], textUnit('Brand new', 'Q new'), $units[0]];

    saveEdit($document, $form)->assertSessionHasNoErrors();

    $section = $document->sections()->first();

    expect($section->units()->orderBy('position')->pluck('prompt')->all())->toBe(['Q2', 'Q new', 'Q1'])
        ->and($section->units()->orderBy('position')->pluck('position')->all())->toBe([1, 2, 3]);
});

test('removing a never-practiced section removes it, and a new section can be added', function () {
    $document = savedText();
    $form = editForm($document);
    $form['sections'][1] = ['title' => 'Brand new part', 'units' => [textUnit('New answer')]];

    saveEdit($document, $form)->assertSessionHasNoErrors();

    expect($document->sections()->pluck('title')->all())->toBe(['Part One', 'Brand new part'])
        ->and(Unit::where('prompt', 'Q3')->exists())->toBeFalse();
});

test('a removed section with history leaves no empty heading', function () {
    $document = savedText();
    schedule(Unit::where('prompt', 'Q3')->sole());

    $form = editForm($document);
    unset($form['sections'][1]);
    saveEdit($document, $form)->assertSessionHasNoErrors();

    $this->get(route('documents.show', $document))->assertInertia(fn (Assert $page) => $page->has('sections', 1));
    $this->get(route('documents.edit', $document))->assertInertia(fn (Assert $page) => $page->has('sections', 1));
});

test('starting a section partway through keeps every item\'s history', function () {
    $document = savedText();
    $first = Unit::where('prompt', 'Q1')->sole();
    $second = Unit::where('prompt', 'Q2')->sole();
    schedule($first);
    schedule($second);

    $form = editForm($document);
    $moved = array_pop($form['sections'][0]['units']);
    array_splice($form['sections'], 1, 0, [['id' => null, 'title' => 'New part', 'units' => [$moved]]]);

    saveEdit($document, $form)->assertSessionHasNoErrors();

    expect($document->sections()->pluck('title')->all())->toBe(['Part One', 'New part', 'Part Two'])
        ->and($second->fresh()->section->title)->toBe('New part')
        ->and($second->fresh()->archived_at)->toBeNull()
        ->and($second->fresh()->reviewState->due_on)->toBe('2026-01-11')
        ->and($second->attempts()->count())->toBe(1)
        ->and($first->fresh()->reviewState->due_on)->toBe('2026-01-11');
});

test('combining sections keeps the history of the items', function () {
    storeDocument([
        ['title' => 'Part One', 'units' => [textUnit('First', 'Q1')]],
        ['title' => 'Part Two', 'units' => [textUnit('Second', 'Q2'), textUnit('Third', 'Q3')]],
    ]);
    $document = Document::sole();
    $unit = Unit::where('prompt', 'Q2')->sole();
    schedule($unit);

    $form = editForm($document);
    array_push($form['sections'][0]['units'], ...$form['sections'][1]['units']);
    unset($form['sections'][1]);

    saveEdit($document, $form)->assertSessionHasNoErrors();

    expect($unit->fresh()->section->title)->toBe('Part One')
        ->and($unit->fresh()->reviewState->due_on)->toBe('2026-01-11')
        ->and($unit->attempts()->count())->toBe(1)
        ->and($document->sections()->sole()->units()->orderBy('position')->pluck('prompt')->all())->toBe(['Q1', 'Q2', 'Q3']);

    $this->get(route('documents.show', $document))->assertInertia(fn (Assert $page) => $page->has('sections', 1));
    $this->get(route('documents.edit', $document))->assertInertia(fn (Assert $page) => $page->has('sections', 1));
});

test('items from another text can not be taken over', function () {
    $document = savedText();
    $other = Document::factory()->for($this->user)->create();
    $section = Section::factory()->for($other)->create();
    $unit = Unit::factory()->for($section)->for($this->user)->create(['recitation_text' => 'Other text']);

    $form = editForm($document);
    $form['sections'][0]['units'][0]['id'] = $unit->id;
    saveEdit($document, $form)->assertSessionHasErrors('sections.0.units.0.id');

    $form = editForm($document);
    $form['sections'][0]['id'] = $section->id;
    saveEdit($document, $form)->assertSessionHasErrors('sections.0.id');

    expect($unit->fresh()->recitation_text)->toBe('Other text');
});

test('edits follow the same rules as a new text', function () {
    $document = savedText();

    $form = editForm($document);
    $form['title'] = '';
    saveEdit($document, $form)->assertSessionHasErrors('title');

    $form = editForm($document);
    $form['sections'][0]['units'][0]['recitation_text'] = '...';
    saveEdit($document, $form)->assertSessionHasErrors('sections.0.units.0.recitation_text');

    saveEdit($document, ['title' => 'x', 'sections' => []])->assertSessionHasErrors('sections');

    expect($document->fresh()->title)->toBe('Catechism');
});

test('deleting a text takes its cards, schedules, history and open recitations with it', function () {
    $document = savedText();
    $first = Unit::where('prompt', 'Q1')->sole();
    schedule($first);
    schedule(Unit::where('prompt', 'Q2')->sole());
    $session = RecitationSession::create(['user_id' => $this->user->id, 'unit_ids' => [$first->id], 'threshold' => 85, 'hinted' => []]);
    $kept = Document::factory()->for($this->user)->create(['title' => 'Kept']);

    // A card retired by an edit goes too.
    $form = editForm($document);
    array_shift($form['sections'][0]['units']);
    saveEdit($document, $form);
    expect($first->fresh()->archived_at)->not->toBeNull();

    $this->delete(route('documents.destroy', $document))
        ->assertRedirect(route('library.index'))
        ->assertInertiaFlash('toast.message', 'Catechism is out of your library.');

    expect(Document::pluck('id')->all())->toBe([$kept->id])
        ->and(Section::where('document_id', $document->id)->count())->toBe(0)
        ->and(Unit::count())->toBe(0)
        ->and(ReviewState::count())->toBe(0)
        ->and(Attempt::count())->toBe(0)
        ->and(RecitationSession::find($session->id))->toBeNull();
});

test('a creed or catechism is added as the user’s own text, split into sections', function () {
    $this->post(route('documents.store-starter'), ['starter' => 'westminster-shorter-catechism'])
        ->assertInertiaFlash('toast.message', 'Added Westminster Shorter Catechism.');

    $document = Document::sole();
    $sections = $document->sections()->orderBy('position')->get();

    expect($document->user_id)->toBe($this->user->id)
        ->and($document->title)->toBe('Westminster Shorter Catechism')
        ->and($sections)->toHaveCount(11)
        ->and($sections[0]->title)->toBe('Questions 1–10')
        ->and($sections[10]->title)->toBe('Questions 101–107')
        ->and($document->units()->count())->toBe(107)
        ->and($sections[0]->units()->orderBy('position')->first()->prompt)->toBe('What is the chief end of man?')
        ->and($sections[0]->units()->orderBy('position')->first()->recitation_text)->toStartWith('Man’s chief end is to glorify God')
        ->and(ReviewState::count())->toBe(0);
});

test('adding a starter text it already has opens the one the user has', function () {
    $this->post(route('documents.store-starter'), ['starter' => 'apostles-creed']);
    $document = Document::sole();
    // Shows the first toast, so it's gone.
    $this->get(route('documents.show', $document));

    $this->post(route('documents.store-starter'), ['starter' => 'apostles-creed'])
        ->assertRedirect(route('documents.show', $document))
        ->assertInertiaFlashMissing('toast');

    expect(Document::count())->toBe(1)
        ->and($document->units()->count())->toBe(3);
});

test('another user’s copy of a starter text is not theirs', function () {
    $this->post(route('documents.store-starter'), ['starter' => 'apostles-creed']);
    $this->actingAs(User::factory()->create())->post(route('documents.store-starter'), ['starter' => 'apostles-creed']);

    expect(Document::count())->toBe(2)
        ->and(Document::pluck('user_id')->unique())->toHaveCount(2);
});

test('only a known starter text can be added', function (?string $starter) {
    $this->post(route('documents.store-starter'), ['starter' => $starter])->assertSessionHasErrors('starter');

    expect(Document::count())->toBe(0);
})->with(['unknown' => ['the-heidelberg-catechism'], 'missing' => [null]]);

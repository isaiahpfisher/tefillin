<?php

use App\Bible\Book;
use App\Models\Document;
use App\Models\Passage;
use App\Models\RecitationSession;
use App\Models\Section;
use App\Models\TranscriptionUsage;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use App\Services\Transcription\FakeTranscriber;
use App\Services\Transcription\Transcriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

const PAGE_SECRET = 'For God so loved the world';

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->app->instance(Transcriber::class, new FakeTranscriber);

    $this->document = Document::factory()->for($this->user)->create(['title' => 'My Catechism']);
    $this->section = Section::factory()->for($this->document)->create(['title' => 'Part one']);
    $this->unit = Unit::factory()->for($this->section)->for($this->user)->create(['position' => 1, 'prompt' => 'A question?', 'recitation_text' => PAGE_SECRET]);
});

function finishPageSession(string $id, string $transcript)
{
    return test()->post(route('recitations.finish', $id), [
        'audio' => UploadedFile::fake()->create('recitation.webm', 10, 'audio/webm'),
        'fake_transcript' => $transcript,
    ], ['Accept' => 'application/json']);
}

function startPageSession(array $body): string
{
    return test()->postJson(route('recitations.store'), $body)->assertCreated()->json('id');
}

test('guests are redirected to log in', function () {
    auth()->logout();

    $this->get(route('recitations.create', ['units' => [$this->unit->id]]))->assertRedirect(route('login'));
});

test('the page shows the prompt, never the text, and creates no session', function () {
    $response = $this->get(route('recitations.create', ['units' => [$this->unit->id]]));

    $response->assertInertia(fn (Assert $page) => $page
        ->component('recitations/recite')
        ->where('title', 'A question?')
        ->where('cards', ['A question?'])
        ->where('source', 'My Catechism')
        ->where('target.unit_ids', [$this->unit->id])
        ->where('usage.exhausted', false));

    expect($response->getContent())->not->toContain('loved the world')
        ->and(RecitationSession::count())->toBe(0);
});

test('a custom text with no prompt falls back to where it is from', function (?string $sectionTitle, string $expected) {
    $this->section->update(['title' => $sectionTitle]);
    $this->unit->update(['prompt' => null]);

    $this->get(route('recitations.create', ['units' => [$this->unit->id]]))
        ->assertInertia(fn (Assert $page) => $page->where('title', $expected));
})->with([
    'the section' => ['Part one', 'Part one'],
    'the document' => [null, 'My Catechism'],
]);

test('items without prompts are numbered, and recited straight through', function () {
    $this->unit->update(['prompt' => null]);
    $second = Unit::factory()->for($this->section)->for($this->user)->create(['position' => 2, 'prompt' => null, 'recitation_text' => 'Words here']);

    $this->get(route('recitations.create', ['units' => [$this->unit->id, $second->id]]))
        ->assertInertia(fn (Assert $page) => $page->where('cards', [])->where('title', fn (string $title) => str_ends_with($title, ', parts 1–2')));

    $this->get(route('recitations.create', ['units' => [$second->id]]))
        ->assertInertia(fn (Assert $page) => $page->where('cards', [])->where('title', fn (string $title) => str_ends_with($title, ', part 2')));
});

test('a custom passage has a card for each prompt', function () {
    $second = Unit::factory()->for($this->section)->for($this->user)->create(['position' => 2, 'prompt' => 'Another?', 'recitation_text' => 'Words here']);
    $passage = Passage::factory()->for($this->user)->create(['section_id' => $this->section->id, 'translation_id' => null, 'book' => null, 'chapter' => null, 'start_verse' => null, 'end_verse' => null]);
    $passage->units()->sync([$this->unit->id => ['position' => 1], $second->id => ['position' => 2]]);

    $this->get(route('recitations.create', ['passage' => $passage->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('title', 'Part one')
            ->where('cards', ['A question?', 'Another?'])
            ->where('target.passage_id', $passage->id));
});

test('a run of verses is titled by its range and has no cards', function () {
    $kjv = Translation::factory()->create(['code' => 'KJV']);
    $units = collect([1, 2, 3])->map(fn (int $verse) => Unit::factory()->scripture(Book::Romans, 8, $verse, $kjv)->for($this->user)->create());

    $this->get(route('recitations.create', ['units' => $units->pluck('id')->all()]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('title', 'Romans 8:1–3')
            ->where('translation', 'KJV')
            ->where('cards', []));
});

test('items that are not yours, or nothing at all, are not found', function () {
    $other = Unit::factory()->create();
    $passage = Passage::factory()->create();

    $this->get(route('recitations.create'))->assertNotFound();
    $this->get(route('recitations.create', ['units' => [$other->id]]))->assertNotFound();
    $this->get(route('recitations.create', ['passage' => $passage->id]))->assertNotFound();
    $this->get(route('recitations.create', ['units' => ['nonsense']]))->assertNotFound();
});

test('an exhausted allowance is shown on the page', function () {
    TranscriptionUsage::create(['user_id' => $this->user->id, 'practiced_on' => $this->user->today()->date, 'seconds' => 999999]);

    $this->get(route('recitations.create', ['units' => [$this->unit->id]]))
        ->assertInertia(fn (Assert $page) => $page->where('usage.exhausted', true));
});

test('in development the fake transcript is what gets graded', function () {
    $id = startPageSession(['unit_ids' => [$this->unit->id]]);

    finishPageSession($id, PAGE_SECRET)->assertOk()->assertJsonPath('units.0.grade', 'easy');
});

test('in development there is no stream, so live feedback judges the typed transcript', function () {
    $id = startPageSession(['unit_ids' => [$this->unit->id]]);

    $this->post(route('recitations.stream', $id), [], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('url', null);
    $this->post(route('recitations.live', $id), ['transcript' => PAGE_SECRET], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('reached_end', true);
});

test('the results page shows the graded text and how to recite again', function () {
    $id = startPageSession(['unit_ids' => [$this->unit->id]]);
    finishPageSession($id, 'for god so loved');

    $this->get(route('recitations.show', $id))->assertInertia(fn (Assert $page) => $page
        ->component('recitations/results')
        ->where('passage', null)
        ->where('units.0.label', 'A question?')
        ->where('units.0.grade', 'again')
        ->where('units.0.words.0.target', 'For')
        ->where('units.0.words.5.status', 'missing')
        ->where('again.units', [$this->unit->id])
        ->has('units.0.next_due_on'));
});

test('a passage results page offers the passage again', function () {
    $second = Unit::factory()->for($this->section)->for($this->user)->create(['position' => 2, 'prompt' => 'Another?', 'recitation_text' => 'Words here']);
    $passage = Passage::factory()->for($this->user)->create(['section_id' => $this->section->id, 'translation_id' => null, 'book' => null, 'chapter' => null, 'start_verse' => null, 'end_verse' => null]);
    $passage->units()->sync([$this->unit->id => ['position' => 1], $second->id => ['position' => 2]]);

    $id = startPageSession(['passage_id' => $passage->id]);
    finishPageSession($id, PAGE_SECRET.' words here');

    $this->get(route('recitations.show', $id))->assertInertia(fn (Assert $page) => $page
        ->where('passage.label', 'Part one')
        ->where('passage.grade', 'easy')
        ->has('units', 2)
        ->where('again.passage', $passage->id));
});

test('results are not available before finishing, or to another user', function () {
    $id = startPageSession(['unit_ids' => [$this->unit->id]]);

    $this->get(route('recitations.show', $id))->assertNotFound();

    finishPageSession($id, PAGE_SECRET);

    $this->actingAs(User::factory()->create());
    $this->get(route('recitations.show', $id))->assertNotFound();
});

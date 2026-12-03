<?php

use App\Enums\GradingMode;
use App\Grading\Judge\RecitationJudge;
use App\Library\CreateDocument;
use App\Models\RecitationSession;
use App\Models\Unit;
use App\Models\User;
use App\Recitation\RecitationPrompts;
use App\Services\Transcription\FakeTranscriber;
use App\Services\Transcription\Transcriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->transcriber = new FakeTranscriber;
    $this->app->instance(Transcriber::class, $this->transcriber);

    $this->document = app(CreateDocument::class)($this->user, 'Psalm 117 (ESV)', [['title' => null, 'units' => [
        ['prompt' => 'Psalm 117:1', 'recitation_text' => 'These are the words of one verse.'],
        ['prompt' => 'Psalm 117:2', 'recitation_text' => 'Here is another, a little different.'],
    ]]]);
    $this->units = Unit::orderBy('position')->get();
});

function reciteCustomVerses(string $said): RecitationSession
{
    $headers = ['Accept' => 'application/json'];
    $id = test()->post(route('recitations.store'), ['unit_ids' => test()->units->pluck('id')->all()], $headers)->assertCreated()->json('id');
    $session = RecitationSession::findOrFail($id);
    test()->transcriber->push($said);
    test()->post(route('recitations.finish', $session), ['audio' => UploadedFile::fake()->create('a.webm', 10, 'audio/webm')], $headers)->assertOk();

    return $session;
}

test('verses labelled with references are recited straight through', function () {
    $this->get(route('recitations.create', ['units' => $this->units->pluck('id')->all()]))
        ->assertInertia(fn (Assert $page) => $page->where('cards', [])->where('title', 'Psalm 117'));
});

test('word for word, saying a verse’s reference aloud isn’t a mistake either', function () {
    $session = reciteCustomVerses('Psalm 117 These are the words of one verse here is another a little different');

    expect(app(RecitationJudge::class)->calls)->toBe([]);

    $this->get(route('recitations.show', $session))->assertInertia(fn (Assert $page) => $page->where('score', 100));
});

test('the judge is told each verse’s reference, so saying it aloud isn’t a mistake', function () {
    $this->user->update(['grading_mode' => GradingMode::Meaning]);
    $session = reciteCustomVerses('Psalm 117 These are the words of one verse here is another a little different');

    expect(array_column(app(RecitationJudge::class)->calls[0]['items'], 'label'))->toBe(['Psalm 117:1 (ESV)', 'Psalm 117:2 (ESV)']);

    $this->get(route('recitations.show', $session))->assertInertia(fn (Assert $page) => $page
        ->where('score', 100)
        ->where('units.0.label', 'Psalm 117:1')
        ->where('units.0.prompt', null)
        ->where('units.1.score', 100));
});

test('only a reference to one verse counts as one', function (?string $prompt, bool $isReference) {
    $unit = $this->units[0]->fill(['prompt' => $prompt]);

    expect(RecitationPrompts::reference($unit) !== null)->toBe($isReference)
        ->and(RecitationPrompts::question($unit))->toBe($isReference ? null : $prompt);
})->with([
    ['Galatians 1:24', true],
    ['Jude 3', true],
    ['What is God?', false],
    ['Job', false],
    ['Day 3', false],
    ['Psalm 23', false],
    ['Psalm 23:99', false],
    [null, false],
]);

test('a custom text with ESV in its title has the notice on every screen', function (string $title, bool $isEsv) {
    $this->document->update(['title' => $title]);
    $session = reciteCustomVerses('these are the words');
    $code = $isEsv ? 'ESV' : null;

    $this->get(route('documents.show', $this->document))
        ->assertInertia(fn (Assert $page) => $page->where('is_esv', $isEsv));

    foreach ([
        route('recitations.create', ['units' => $this->units->pluck('id')->all()]),
        route('recitations.show', $session),
        route('history.unit', $this->units[0]),
    ] as $url) {
        $this->get($url)->assertInertia(fn (Assert $page) => $page->where('is_esv', $isEsv)->where('translation', $code));
    }
})->with([
    ['Psalm 117 (ESV)', true],
    ['My esv verses', true],
    ['Psalm 117', false],
    ['Canvesving', false],
]);

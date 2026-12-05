<?php

use App\Bible\Book;
use App\Enums\Grade;
use App\Enums\GradingMode;
use App\Grading\Judge\JudgingFailed;
use App\Grading\Judge\Note;
use App\Grading\Judge\NoteKind;
use App\Grading\Judge\RecitationJudge;
use App\Grading\Judge\Verdict;
use App\Models\Attempt;
use App\Models\Document;
use App\Models\RecitationSession;
use App\Models\ReviewState;
use App\Models\Section;
use App\Models\TranscriptionUsage;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use App\Models\Verse;
use App\Services\Transcription\FakeTranscriber;
use App\Services\Transcription\Transcriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

const JOHN_3_16 = 'For God so loved the world, that he gave his only begotten Son, that whosoever believeth in him should not perish, but have everlasting life.';
const JOHN_3_17 = 'For God sent not his Son into the world to condemn the world; but that the world through him might be saved.';

beforeEach(function () {
    // Only Meaning goes to the judge. Word for word is graded locally (WordForWordRecitationTest).
    $this->user = User::factory()->create(['grading_mode' => GradingMode::Meaning]);
    $this->actingAs($this->user);

    $this->transcriber = new FakeTranscriber;
    $this->app->instance(Transcriber::class, $this->transcriber);
    $this->judge = app(RecitationJudge::class);

    $kjv = Translation::factory()->create(['code' => 'KJV']);

    foreach ([16 => JOHN_3_16, 17 => JOHN_3_17] as $verse => $text) {
        (new Verse)->forceFill(['translation_id' => $kjv->id, 'book' => Book::John, 'chapter' => 3, 'verse' => $verse, 'text' => $text])->save();
    }

    $this->verses = collect([16, 17])->map(fn (int $verse) => Unit::factory()->scripture(Book::John, 3, $verse, $kjv)->for($this->user)->create());

    $section = Section::factory()->for(Document::factory()->for($this->user)->create(['title' => 'Catechism']))->create();
    $this->card = Unit::factory()->for($section)->for($this->user)->create(['position' => 1, 'prompt' => 'What is God?', 'recitation_text' => 'God is a Spirit.']);
});

function judgedPost(string $route, ?RecitationSession $session = null, array $data = []): TestResponse
{
    return test()->post($session === null ? route("recitations.{$route}") : route("recitations.{$route}", $session), $data, ['Accept' => 'application/json']);
}

function startJudged(array $unitIds): RecitationSession
{
    return RecitationSession::findOrFail(judgedPost('store', data: ['unit_ids' => $unitIds])->assertCreated()->json('id'));
}

function finishJudged(RecitationSession $session): TestResponse
{
    return judgedPost('finish', $session, ['audio' => UploadedFile::fake()->create('recitation.webm', 10, 'audio/webm')]);
}

test('the judge gets each verse’s label and text, and the whole transcript', function () {
    $session = startJudged($this->verses->pluck('id')->all());
    $this->transcriber->push('for god so loved the world for god sent not his son');

    finishJudged($session)->assertOk();

    expect($this->judge->calls)->toHaveCount(1)
        ->and($this->judge->calls[0]['items'])->toBe([
            ['label' => 'John 3:16 (KJV)', 'text' => JOHN_3_16],
            ['label' => 'John 3:17 (KJV)', 'text' => JOHN_3_17],
        ])
        ->and($this->judge->calls[0]['said'])->toBe('for god so loved the world for god sent not his son');
});

test('a recitation is graded in the mode it started in', function () {
    $session = startJudged($this->verses->pluck('id')->all());
    $this->user->update(['grading_mode' => GradingMode::Verbatim]);
    $this->transcriber->push('god loved the world so much he gave his son');

    finishJudged($session)->assertOk();

    expect($this->judge->calls)->toHaveCount(1);

    $this->user->update(['grading_mode' => GradingMode::Verbatim]);
    $session = startJudged($this->verses->pluck('id')->all());
    $this->user->update(['grading_mode' => GradingMode::Meaning]);
    $this->transcriber->push('for god so loved the world');

    finishJudged($session)->assertOk();

    expect($this->judge->calls)->toHaveCount(1);
});

test('a card is labelled by its question', function () {
    $session = startJudged([$this->card->id]);
    $this->transcriber->push('God is a Spirit');

    finishJudged($session)->assertOk();

    expect($this->judge->calls[0]['items'])->toBe([['label' => 'What is God?', 'text' => 'God is a Spirit.']]);
});

test('each verse gets its own verdict, grade and schedule', function () {
    $this->judge->push([
        new Verdict(100, 'for god so loved the world', 'Word for word.'),
        new Verdict(70, 'for god sent his son', 'Half of it.'),
    ]);
    $session = startJudged($this->verses->pluck('id')->all());

    $response = finishJudged($session)->assertOk();

    expect(array_column($response->json('units'), 'score'))->toEqual([100, 70])
        ->and(array_column($response->json('units'), 'grade'))->toBe(['good', 'again'])
        ->and(array_column($response->json('units'), 'said'))->toBe(['for god so loved the world', 'for god sent his son'])
        ->and(Attempt::orderBy('id')->pluck('accuracy')->all())->toEqual([100.0, 70.0])
        ->and(ReviewState::count())->toBe(2);
});

test('the grade bands follow the passing score', function (int $score, int $threshold, Grade $grade) {
    $this->user->update(['threshold' => $threshold]);
    $this->judge->push([new Verdict($score, 'god is a spirit', '')]);
    $session = startJudged([$this->card->id]);

    finishJudged($session)->assertOk()->assertJsonPath('units.0.grade', $grade->value);
})->with([
    'below the passing score' => [84, 85, Grade::Again],
    'passing, with slips' => [85, 85, Grade::Hard],
    'passing, below 98' => [97, 85, Grade::Hard],
    '98 up' => [98, 85, Grade::Good],
    'perfect is still only good' => [100, 85, Grade::Good],
    'a high passing score still fails' => [95, 99, Grade::Again],
]);

test('each hinted word costs its share of the score', function () {
    // Six words: "For God so loved the world" without the rest of the verse.
    $this->card->update(['recitation_text' => 'For God so loved the world']);
    $this->user->update(['threshold' => 60]);

    $plain = startJudged([$this->card->id]);
    $this->judge->push([new Verdict(100, 'for god so loved the world', 'Word for word.')]);
    finishJudged($plain)->assertOk()->assertJsonPath('units.0.score', 100)->assertJsonPath('units.0.grade', 'good');

    $hinted = startJudged([$this->card->id]);
    judgedPost('hint', $hinted)->assertExactJson(['word' => 'For']);
    judgedPost('hint', $hinted)->assertExactJson(['word' => 'God']);
    $this->judge->push([new Verdict(100, 'for god so loved the world', 'Word for word.')]);

    finishJudged($hinted)->assertOk()
        ->assertJsonPath('units.0.score', 67)
        ->assertJsonPath('units.0.grade', 'hard')
        ->assertJsonPath('units.0.hinted', ['For', 'God']);

    expect(Attempt::latest('id')->first()->accuracy)->toBe(66.7);
});

test('hints never take the score below zero', function () {
    $this->card->update(['recitation_text' => 'God is']);
    $session = startJudged([$this->card->id]);
    judgedPost('hint', $session);
    judgedPost('hint', $session);
    $this->judge->push([new Verdict(40, 'god', '')]);

    finishJudged($session)->assertOk()->assertJsonPath('units.0.score', 0);
});

test('a verse with nothing said for it is marked skipped', function () {
    $this->judge->push([
        new Verdict(100, 'for god so loved the world', 'Word for word.'),
        new Verdict(0, '', 'Not said.', [new Note(NoteKind::Missed, JOHN_3_17, JOHN_3_17, '', true, 'Not said')]),
    ]);
    $session = startJudged($this->verses->pluck('id')->all());

    $response = finishJudged($session)->assertOk();

    expect($session->fresh()->outcome)->toBe(['skipped' => [1], 'unanswered' => 0])
        ->and(array_column($response->json('units'), 'skipped'))->toBe([false, true])
        ->and($response->json('units.1.grade'))->toBe('again');
});

test('a verse said badly is not skipped, even with a score of zero', function () {
    $this->judge->push([
        new Verdict(0, 'something else entirely', 'Not this verse.'),
        new Verdict(0, '', 'Not said.'),
    ]);
    $session = startJudged($this->verses->pluck('id')->all());

    finishJudged($session)->assertOk();

    expect($session->fresh()->outcome['skipped'])->toBe([1]);
});

test('a grading failure records nothing, and a retry grades the kept transcript without transcribing again', function () {
    $session = startJudged([$this->card->id]);
    $this->transcriber->push('god is a spirit', 8.0);
    $this->judge->push(new JudgingFailed('Claude is down.'));

    finishJudged($session)
        ->assertServiceUnavailable()
        ->assertJsonPath('error', 'grading_failed');

    $session->refresh();

    expect(Attempt::count())->toBe(0)
        ->and(ReviewState::count())->toBe(0)
        ->and($session->isCompleted())->toBeFalse()
        ->and($session->transcript)->toBe('god is a spirit')
        ->and(TranscriptionUsage::sole()->seconds)->toBe(8.0);

    finishJudged($session)->assertOk()->assertJsonPath('units.0.grade', 'good');

    expect($this->transcriber->calls())->toHaveCount(1)
        ->and(array_column($this->judge->calls, 'said'))->toBe(['god is a spirit', 'god is a spirit'])
        ->and(TranscriptionUsage::sole()->seconds)->toBe(8.0)
        ->and(Attempt::count())->toBe(1)
        ->and($session->fresh()->transcript)->toBeNull();
});

test('a grading failure keeps the answered cards for a retry', function () {
    $session = startJudged([$this->card->id]);
    $this->transcriber->push('God is a Spirit', 3.0);
    $this->post(route('recitations.answer', [$session, 0]), ['audio' => UploadedFile::fake()->create('a.webm', 10, 'audio/webm')], ['Accept' => 'application/json'])->assertOk();
    $this->judge->push(new JudgingFailed('Claude is down.'));

    judgedPost('finish', $session, ['answered' => 1])->assertServiceUnavailable()->assertJsonPath('error', 'grading_failed');

    expect($session->fresh()->answers)->not->toBeNull()
        ->and(Attempt::count())->toBe(0);

    judgedPost('finish', $session, ['answered' => 1])->assertOk()->assertJsonPath('units.0.grade', 'good');

    expect($this->transcriber->calls())->toHaveCount(1)
        ->and($this->judge->calls[1]['said'])->toBe(['God is a Spirit']);
});

test('the judge’s notes and summary are saved with the attempt and shown on the results page', function () {
    $notes = [
        new Note(NoteKind::Changed, 'everlasting', 'have everlasting life', 'eternal', true, 'A different word'),
        new Note(NoteKind::Changed, 'believeth', 'whosoever believeth in', 'believes', false, 'Modern English'),
        new Note(NoteKind::Missed, 'only begotten', 'his only begotten Son', '', true, 'Left out'),
    ];
    $this->judge->push([new Verdict(92, 'for god so loved the world that he gave his son', 'Two words changed.', $notes)]);
    $session = startJudged([$this->verses[0]->id]);

    finishJudged($session)->assertOk()->assertJsonPath('units.0.notes.0.said', 'eternal');

    $attempt = Attempt::sole();
    $saved = array_map(fn (Note $note) => $note->toArray(), $notes);

    expect($attempt->notes)->toBe($saved)
        ->and($attempt->summary)->toBe('Two words changed.')
        ->and($attempt->transcript)->toBe('for god so loved the world that he gave his son')
        ->and($attempt->target_text)->toBe(JOHN_3_16);

    $this->get(route('recitations.show', $session))->assertInertia(fn (Assert $page) => $page
        ->component('recitations/results')
        ->where('title', 'John 3:16')
        ->where('translation', 'KJV')
        ->where('score', 92)
        ->where('grade', 'hard')
        ->where('units.0.summary', 'Two words changed.')
        ->where('units.0.notes', $saved)
        ->where('units.0.text', JOHN_3_16)
        ->where('again.units', [$this->verses[0]->id]));
});

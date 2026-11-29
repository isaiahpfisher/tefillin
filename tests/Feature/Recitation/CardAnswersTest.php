<?php

use App\Enums\Grade;
use App\Enums\Strictness;
use App\Library\CreateDocument;
use App\Models\Attempt;
use App\Models\Passage;
use App\Models\RecitationSession;
use App\Models\TranscriptionUsage;
use App\Models\Unit;
use App\Models\User;
use App\Services\Transcription\FakeTranscriber;
use App\Services\Transcription\Transcriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

const CARDS = [
    'What is the chief end of man?' => 'Man’s chief end is to glorify God, and to enjoy him forever.',
    'What is God?' => 'God is a Spirit, infinite, eternal, and unchangeable.',
    'Are there more Gods than one?' => 'There is but one only, the living and true God.',
];

beforeEach(function () {
    $this->user = User::factory()->create(['strictness' => Strictness::Verbatim]);
    $this->actingAs($this->user);

    $this->transcriber = new FakeTranscriber;
    $this->app->instance(Transcriber::class, $this->transcriber);

    app(CreateDocument::class)($this->user, 'Catechism', [[
        'title' => 'Part one',
        'units' => collect(CARDS)->map(fn (string $answer, string $prompt) => ['prompt' => $prompt, 'recitation_text' => $answer])->values()->all(),
    ]]);

    $this->passage = Passage::sole();
    $this->units = Unit::orderBy('position')->get();
});

function startCards(array $target): RecitationSession
{
    return RecitationSession::findOrFail(cardPost(route('recitations.store'), $target)->assertCreated()->json('id'));
}

function cardPost(string $url, array $data = []): TestResponse
{
    return test()->post($url, $data, ['Accept' => 'application/json']);
}

function answerCard(RecitationSession $session, int $card, ?string $said): TestResponse
{
    if ($said === null) {
        return cardPost(route('recitations.answer', [$session, $card]), ['skipped' => 1]);
    }

    test()->transcriber->push($said, 4.0);

    return cardPost(route('recitations.answer', [$session, $card]), ['audio' => UploadedFile::fake()->create('answer.webm', 10, 'audio/webm')]);
}

function finishCards(RecitationSession $session, int $answered): TestResponse
{
    return cardPost(route('recitations.finish', $session), ['answered' => $answered]);
}

test('answering every card perfectly passes, even after reading each question aloud', function () {
    $session = startCards(['passage_id' => $this->passage->id]);

    foreach (array_keys(CARDS) as $card => $prompt) {
        answerCard($session, $card, $prompt.' '.CARDS[$prompt])->assertOk();
    }

    expect(Attempt::count())->toBe(0);

    finishCards($session, 3)->assertOk()
        ->assertJsonPath('passage.grade', 'easy')
        ->assertJsonPath('passage.errors', 0)
        ->assertJsonPath('units.1.prompt', 'What is God?')
        ->assertJsonPath('units.1.source', 'Catechism')
        // Still shown as said, but not as a mistake.
        ->assertJsonPath('units.1.words.0.spoken', 'What is God?')
        ->assertJsonPath('units.1.words.0.forgiveness', 'prompt')
        ->assertJsonPath('units.1.words.0.counts', false)
        ->assertJsonPath('unanswered', 0);

    // The whole recitation has a transcript; the cards within it don't.
    expect(Attempt::whereNotNull('transcript')->count())->toBe(1)
        ->and(Attempt::count())->toBe(4)
        ->and($session->fresh()->answers)->toBeNull()
        ->and(TranscriptionUsage::sole()->seconds)->toBe(12.0);
});

test('reading a single question aloud does not count against its answer', function () {
    $session = startCards(['unit_ids' => [$this->units[0]->id]]);
    $this->transcriber->push(array_key_first(CARDS).' '.CARDS[array_key_first(CARDS)]);

    cardPost(route('recitations.finish', $session), ['audio' => UploadedFile::fake()->create('answer.webm', 10, 'audio/webm')])
        ->assertOk()
        ->assertJsonPath('units.0.grade', 'easy')
        ->assertJsonPath('units.0.words.0.spoken', 'What is the chief end of man?');
});

test('a wrong answer only affects its own card', function () {
    $session = startCards(['unit_ids' => $this->units->pluck('id')->all()]);

    answerCard($session, 0, CARDS['What is the chief end of man?']);
    // Word for word, the next card's answer.
    answerCard($session, 1, CARDS['Are there more Gods than one?']);
    answerCard($session, 2, CARDS['Are there more Gods than one?']);

    $results = finishCards($session, 3)->assertOk()->json();

    expect(array_column($results['units'], 'grade'))->toBe(['easy', 'again', 'easy'])
        ->and(array_column($results['units'], 'out_of_order'))->toBe([false, false, false])
        ->and(Attempt::pluck('transcript')->unique())->toHaveCount(2);
});

test('a card the user did not know is missed, and nothing is transcribed', function () {
    $session = startCards(['passage_id' => $this->passage->id]);

    answerCard($session, 0, CARDS['What is the chief end of man?']);
    answerCard($session, 1, null)->assertOk();
    answerCard($session, 2, CARDS['Are there more Gods than one?']);

    $results = finishCards($session, 3)->assertOk()->json();

    expect(array_column($results['units'], 'grade'))->toBe(['easy', 'again', 'easy'])
        ->and(array_column($results['units'], 'skipped'))->toBe([false, true, false])
        ->and($results['passage']['grade'])->toBe('again')
        ->and($this->transcriber->calls())->toHaveCount(2);
});

test('stopping early grades only the cards that were answered', function () {
    $session = startCards(['passage_id' => $this->passage->id]);
    answerCard($session, 0, CARDS['What is the chief end of man?']);

    finishCards($session, 1)->assertOk()
        ->assertJsonPath('passage', null)
        ->assertJsonCount(1, 'units')
        ->assertJsonPath('unanswered', 2);

    expect($this->units[0]->reviewState()->exists())->toBeTrue()
        ->and($this->units[1]->reviewState()->exists())->toBeFalse()
        ->and($this->passage->reviewState()->exists())->toBeFalse();

    $this->get(route('recitations.show', $session))->assertOk();
});

test('nothing is graded while an answer is missing', function () {
    $session = startCards(['passage_id' => $this->passage->id]);
    answerCard($session, 0, 'Man’s chief end');
    answerCard($session, 2, 'There is but one only');

    finishCards($session, 3)->assertConflict()->assertJsonPath('error', 'answers_missing');
    finishCards($session, 4)->assertConflict();

    expect(Attempt::count())->toBe(0)
        ->and($session->fresh()->isCompleted())->toBeFalse();
});

test('a failed transcription can be retried, and a repeat changes nothing', function () {
    $session = startCards(['unit_ids' => $this->units->pluck('id')->all()]);
    $audio = fn () => ['audio' => UploadedFile::fake()->create('answer.webm', 10, 'audio/webm')];

    $this->transcriber->pushFailure();
    cardPost(route('recitations.answer', [$session, 0]), $audio())->assertServiceUnavailable();
    expect($session->fresh()->answers)->toBeNull();

    answerCard($session, 0, 'the first time')->assertOk();
    answerCard($session, 0, 'the second time')->assertOk();

    expect($session->fresh()->answers[0]['text'])->toBe('the first time')
        ->and(TranscriptionUsage::sole()->seconds)->toBe(4.0);
});

test('live feedback follows one card, and shows its question without judging it', function () {
    $session = startCards(['passage_id' => $this->passage->id]);
    $live = fn (string $said, int $card) => cardPost(route('recitations.live', $session), ['transcript' => $said, 'card' => $card])->assertOk();

    $live('What is', 1)->assertExactJson(['judgments' => [['status' => 'ignored', 'text' => 'What is']], 'reached_end' => false]);
    $live('What is God? God is', 1)
        ->assertJsonPath('judgments.0', ['status' => 'ignored', 'text' => 'What is God?'])
        ->assertJsonPath('judgments.1', ['status' => 'correct', 'text' => 'God'])
        ->assertJsonCount(3, 'judgments');
    $live(CARDS['What is God?'], 1)->assertJsonPath('reached_end', true);
    $live(CARDS['What is God?'], 0)->assertJsonPath('reached_end', false);
    cardPost(route('recitations.live', $session), ['transcript' => 'God', 'card' => 3])->assertUnprocessable();
});

test('hints stay within the current card and count against it', function () {
    $session = startCards(['passage_id' => $this->passage->id]);
    $hint = fn (int $card) => cardPost(route('recitations.hint', $session), ['card' => $card])->assertOk()->json('word');

    expect($hint(1))->toBe('God')->and($hint(1))->toBe('is');

    foreach (range(1, 6) as $ignored) {
        $hint(1);
    }

    expect($hint(1))->toBeNull()->and($hint(2))->toBe('There');

    foreach (array_values(CARDS) as $card => $answer) {
        answerCard($session, $card, $answer);
    }

    $results = finishCards($session, 3)->json();

    expect(array_column($results['units'], 'errors'))->toBe([0, 8, 1])
        ->and($results['units'][0]['grade'])->toBe(Grade::Easy->value);
});

test('someone else cannot answer, and a card must exist', function () {
    $session = startCards(['passage_id' => $this->passage->id]);

    answerCard($session, 3, 'There is no fourth card')->assertNotFound();
    cardPost(route('recitations.answer', [$session, 0]))->assertUnprocessable();

    $this->actingAs(User::factory()->create());
    answerCard($session, 0, null)->assertNotFound();
});

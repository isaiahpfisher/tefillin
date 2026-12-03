<?php

use App\Enums\Grade;
use App\Enums\GradingMode;
use App\Grading\Judge\RecitationJudge;
use App\Library\CreateDocument;
use App\Models\Attempt;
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
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->transcriber = new FakeTranscriber;
    $this->app->instance(Transcriber::class, $this->transcriber);
    $this->judge = app(RecitationJudge::class);

    app(CreateDocument::class)($this->user, 'Catechism', [[
        'title' => 'Part one',
        'units' => collect(CARDS)->map(fn (string $answer, string $prompt) => ['prompt' => $prompt, 'recitation_text' => $answer])->values()->all(),
    ]]);

    $this->units = Unit::orderBy('position')->get();
});

function startCards(?array $unitIds = null): RecitationSession
{
    $unitIds ??= test()->units->pluck('id')->all();

    return RecitationSession::findOrFail(cardPost(route('recitations.store'), ['unit_ids' => $unitIds])->assertCreated()->json('id'));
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
    $session = startCards();
    $said = [];

    foreach (array_keys(CARDS) as $card => $prompt) {
        $said[] = $prompt.' '.CARDS[$prompt];
        answerCard($session, $card, $said[$card])->assertOk();
    }

    expect(Attempt::count())->toBe(0)
        ->and($this->judge->calls)->toBe([]);

    finishCards($session, 3)->assertOk()
        ->assertJsonPath('grade', 'easy')
        ->assertJsonPath('units.0.grade', 'easy')
        ->assertJsonPath('units.1.grade', 'easy')
        ->assertJsonPath('units.2.grade', 'easy')
        ->assertJsonPath('units.1.prompt', 'What is God?')
        ->assertJsonPath('units.1.label', 'What is God?')
        ->assertJsonPath('source', 'Catechism')
        ->assertJsonPath('unanswered', 0);

    // Word for word is graded here, never by Claude.
    expect($this->judge->calls)->toBe([]);

    expect(Attempt::count())->toBe(3)
        ->and($session->fresh()->answers)->toBeNull()
        ->and(TranscriptionUsage::sole()->seconds)->toBe(12.0);
});

test('in Meaning mode the cards are judged together, each against what was said for it', function () {
    $this->user->update(['grading_mode' => GradingMode::Meaning]);
    $session = startCards();
    $said = [];

    foreach (array_keys(CARDS) as $card => $prompt) {
        $said[] = $prompt.' '.CARDS[$prompt];
        answerCard($session, $card, $said[$card])->assertOk();
    }

    finishCards($session, 3)->assertOk();

    expect($this->judge->calls)->toHaveCount(1)
        ->and($this->judge->calls[0]['said'])->toBe($said)
        ->and(array_column($this->judge->calls[0]['items'], 'label'))->toBe(array_keys(CARDS))
        ->and(array_column($this->judge->calls[0]['items'], 'text'))->toBe(array_values(CARDS));
});

test('a single card recited in one recording is judged on the whole transcript', function () {
    $said = array_key_first(CARDS).' '.CARDS[array_key_first(CARDS)];
    $session = startCards([$this->units[0]->id]);
    $this->transcriber->push($said);

    cardPost(route('recitations.finish', $session), ['audio' => UploadedFile::fake()->create('answer.webm', 10, 'audio/webm')])
        ->assertOk()
        ->assertJsonPath('units.0.grade', 'easy')
        // Apostrophes come back straight.
        ->assertJsonPath('units.0.said', str_replace('’', "'", $said));

    expect($this->judge->calls)->toBe([]);
});

test('a wrong answer only affects its own card', function () {
    $session = startCards();

    answerCard($session, 0, CARDS['What is the chief end of man?']);
    // Word for word, the next card's answer.
    answerCard($session, 1, CARDS['Are there more Gods than one?']);
    answerCard($session, 2, CARDS['Are there more Gods than one?']);

    $results = finishCards($session, 3)->assertOk()->json();

    expect(array_column($results['units'], 'grade'))->toBe(['easy', 'again', 'easy'])
        ->and(array_column($results['units'], 'skipped'))->toBe([false, false, false])
        ->and(Attempt::pluck('transcript')->unique())->toHaveCount(2);
});

test('a card the user did not know is missed, and nothing is transcribed', function () {
    $session = startCards();

    answerCard($session, 0, CARDS['What is the chief end of man?']);
    answerCard($session, 1, null)->assertOk();
    answerCard($session, 2, CARDS['Are there more Gods than one?']);

    $results = finishCards($session, 3)->assertOk()->json();

    expect(array_column($results['units'], 'grade'))->toBe(['easy', 'again', 'easy'])
        ->and(array_column($results['units'], 'skipped'))->toBe([false, true, false])
        ->and($results['units'][1]['said'])->toBe('')
        ->and($this->transcriber->calls())->toHaveCount(2);
});

test('stopping early grades only the cards that were answered', function () {
    $session = startCards();
    answerCard($session, 0, CARDS['What is the chief end of man?']);

    finishCards($session, 1)->assertOk()
        ->assertJsonCount(1, 'units')
        ->assertJsonPath('unanswered', 2);

    expect($this->units[0]->reviewState()->exists())->toBeTrue()
        ->and($this->units[1]->reviewState()->exists())->toBeFalse()
        ->and(Attempt::count())->toBe(1);

    $this->get(route('recitations.show', $session))->assertOk();
});

test('nothing is graded while an answer is missing', function () {
    $session = startCards();
    answerCard($session, 0, 'Man’s chief end');
    answerCard($session, 2, 'There is but one only');

    finishCards($session, 3)->assertConflict()->assertJsonPath('error', 'answers_missing');
    finishCards($session, 4)->assertConflict();

    expect(Attempt::count())->toBe(0)
        ->and($this->judge->calls)->toBe([])
        ->and($session->fresh()->isCompleted())->toBeFalse();
});

test('a failed transcription can be retried, and a repeat changes nothing', function () {
    $session = startCards();
    $audio = fn () => ['audio' => UploadedFile::fake()->create('answer.webm', 10, 'audio/webm')];

    $this->transcriber->pushFailure();
    cardPost(route('recitations.answer', [$session, 0]), $audio())->assertServiceUnavailable();
    expect($session->fresh()->answers)->toBeNull();

    answerCard($session, 0, 'the first time')->assertOk();
    answerCard($session, 0, 'the second time')->assertOk();

    expect($session->fresh()->answers[0]['text'])->toBe('the first time')
        ->and(TranscriptionUsage::sole()->seconds)->toBe(4.0);
});

test('live feedback follows one card, and does not count its question as the answer', function () {
    $session = startCards();
    $live = fn (string $said, int $card) => cardPost(route('recitations.live', $session), ['transcript' => $said, 'card' => $card])->assertOk();

    expect($live('What is', 1)->json())->toEqual(['progress' => 0, 'reached_end' => false]);
    // Two of the answer's eight words.
    expect($live('What is God? God is', 1)->json())->toEqual(['progress' => 0.25, 'reached_end' => false]);
    $live(CARDS['What is God?'], 1)->assertJsonPath('reached_end', true);
    $live(CARDS['What is God?'], 0)->assertJsonPath('reached_end', false);
    cardPost(route('recitations.live', $session), ['transcript' => 'God', 'card' => 3])->assertUnprocessable();
});

test('hints stay within the current card and count against it', function () {
    $session = startCards();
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

    // Each hint costs its share of the card: all eight of the second, one of the third's ten.
    expect(array_column($results['units'], 'hinted'))->toBe([[], ['God', 'is', 'a', 'Spirit,', 'infinite,', 'eternal,', 'and', 'unchangeable.'], ['There']])
        ->and(array_column($results['units'], 'score'))->toEqual([100, 0, 90])
        ->and(array_column($results['units'], 'grade'))->toBe([Grade::Easy->value, Grade::Again->value, Grade::Good->value]);
});

test('someone else cannot answer, and a card must exist', function () {
    $session = startCards();

    answerCard($session, 3, 'There is no fourth card')->assertNotFound();
    cardPost(route('recitations.answer', [$session, 0]))->assertUnprocessable();

    $this->actingAs(User::factory()->create());
    answerCard($session, 0, null)->assertNotFound();
});

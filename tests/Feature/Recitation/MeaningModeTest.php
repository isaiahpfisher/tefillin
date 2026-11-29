<?php

use App\Enums\Grade;
use App\Enums\Strictness;
use App\Grading\Meaning\FakeSimilarityScorer;
use App\Grading\Meaning\SimilarityScorer;
use App\Models\Attempt;
use App\Models\Document;
use App\Models\RecitationSession;
use App\Models\Section;
use App\Models\Unit;
use App\Models\User;
use App\Services\Transcription\FakeTranscriber;
use App\Services\Transcription\Transcriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;

uses(RefreshDatabase::class);

const SHEPHERD = 'The LORD is my shepherd; I shall not want.';
const SHEPHERD_PARAPHRASE = 'the lord is my shepherd and i will not lack anything';

beforeEach(function () {
    $this->user = User::factory()->create(['strictness' => Strictness::Meaning]);
    $this->actingAs($this->user);

    $this->transcriber = new FakeTranscriber;
    $this->app->instance(Transcriber::class, $this->transcriber);

    $this->scorer = new FakeSimilarityScorer;
    $this->app->instance(SimilarityScorer::class, $this->scorer);

    $section = Section::factory()->for(Document::factory()->for($this->user))->create();
    $this->unit = Unit::factory()->for($section)->for($this->user)->create(['position' => 1, 'recitation_text' => SHEPHERD]);
});

function reciteMeaning(string $said, array $start = []): array
{
    $id = test()->post(route('recitations.store'), ['unit_ids' => [test()->unit->id], ...$start], ['Accept' => 'application/json'])->assertCreated()->json('id');
    test()->transcriber->push($said);

    return test()->post(
        route('recitations.finish', RecitationSession::findOrFail($id)),
        ['audio' => UploadedFile::fake()->create('recitation.webm', 10, 'audio/webm')],
        ['Accept' => 'application/json'],
    )->assertOk()->json();
}

test('a paraphrase passes in Meaning mode and the verdict is stored and shown', function () {
    $results = reciteMeaning(SHEPHERD_PARAPHRASE);
    $attempt = Attempt::sole();

    expect($results['units'][0]['grade'])->toBe(Grade::Easy->value)
        ->and((float) $results['units'][0]['meaning']['kept'])->toBe(100.0)
        ->and($results['units'][0]['accuracy'])->toBeLessThan(95)
        ->and($results['units'][0]['strictness'])->toBe('meaning')
        ->and($results['units'][0]['meaning']['outcome'])->toBe('passed')
        ->and($attempt->strictness)->toBe(Strictness::Meaning)
        ->and($attempt->grade)->toBe(Grade::Easy)
        ->and($attempt->meaning['outcome'])->toBe('passed')
        ->and($attempt->meaning['clauses'])->not->toBeEmpty();
});

test('a dropped negation is graded on the words', function () {
    $results = reciteMeaning('the lord is my shepherd and i will want');

    expect($results['units'][0]['grade'])->toBe(Grade::Again->value)
        ->and($results['units'][0]['meaning']['outcome'])->toBe('rejected')
        ->and(array_column($results['units'][0]['meaning']['clauses'], 'detail'))->toContain('not');
});

test('when the service is down the word grade stands and the results say so', function () {
    $this->scorer->willFail();

    $results = reciteMeaning(SHEPHERD_PARAPHRASE);

    expect($results['units'][0]['grade'])->toBe(Grade::Again->value)
        ->and($results['units'][0]['meaning']['outcome'])->toBe('unavailable');
});

test('word-for-word modes never ask the meaning service and store no verdict', function (Strictness $strictness) {
    $this->user->update(['strictness' => $strictness]);

    $results = reciteMeaning(SHEPHERD_PARAPHRASE);

    expect($this->scorer->calls())->toBe([])
        ->and($results['units'][0]['grade'])->toBe(Grade::Again->value)
        ->and($results['units'][0]['meaning'])->toBeNull()
        ->and(Attempt::sole()->meaning)->toBeNull();
})->with([Strictness::Standard, Strictness::Verbatim]);

test('the practice screen can switch Meaning mode on for one session', function () {
    $this->user->update(['strictness' => Strictness::Standard]);

    $results = reciteMeaning(SHEPHERD_PARAPHRASE, ['strictness' => 'meaning']);

    expect($results['units'][0]['grade'])->toBe(Grade::Easy->value)
        ->and($this->user->fresh()->strictness)->toBe(Strictness::Standard);
});

test('the practice screen can switch Meaning mode off for one session', function () {
    $results = reciteMeaning(SHEPHERD_PARAPHRASE, ['strictness' => 'standard']);

    expect($results['units'][0]['grade'])->toBe(Grade::Again->value)
        ->and($this->scorer->calls())->toBe([]);
});

test('an unknown strictness for a session is rejected', function () {
    $this->post(route('recitations.store'), ['unit_ids' => [$this->unit->id], 'strictness' => 'paraphrase'], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('strictness');
});

test('how much meaning was kept sets when it is next due', function () {
    $interval = function (float $covered): int {
        $this->unit->reviewState()->delete();
        $this->scorer->willCover($covered);
        reciteMeaning(SHEPHERD_PARAPHRASE);

        return $this->unit->reviewState()->sole()->interval_days;
    };

    // First reviews: Easy waits longer than Good, which waits longer than Again.
    config(['tefillin.meaning.min_kept' => 0]);
    $easy = $interval(1.0);
    $good = $interval(0.9);

    config(['tefillin.meaning.min_kept' => 100]);
    $again = $interval(0.5);

    expect($easy)->toBeGreaterThan($good)->and($good)->toBeGreaterThan($again);
});

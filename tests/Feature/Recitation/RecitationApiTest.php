<?php

use App\Bible\Book;
use App\Enums\Grade;
use App\Enums\Strictness;
use App\Models\Attempt;
use App\Models\Collection;
use App\Models\Document;
use App\Models\Passage;
use App\Models\RecitationSession;
use App\Models\ReviewState;
use App\Models\Section;
use App\Models\TranscriptionUsage;
use App\Models\Translation;
use App\Models\Unit;
use App\Models\User;
use App\Models\Verse;
use App\Recitation\Vocabulary;
use App\Services\Esv\EsvClient;
use App\Services\Esv\EsvRequestFailed;
use App\Services\Esv\FakeEsvClient;
use App\Services\Transcription\FakeTranscriber;
use App\Services\Transcription\Transcriber;
use App\Services\Transcription\TranscriptionFailed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

const SECRET_ONE = 'For God so loved the world';
const SECRET_TWO = 'that he gave his only begotten Son';

beforeEach(function () {
    $this->user = User::factory()->create(['timezone' => 'America/Chicago']);
    $this->actingAs($this->user);

    $this->transcriber = new FakeTranscriber;
    $this->app->instance(Transcriber::class, $this->transcriber);

    $section = Section::factory()->for(Document::factory()->for($this->user))->create(['title' => 'Part one']);
    $this->first = Unit::factory()->for($section)->for($this->user)->create(['position' => 1, 'prompt' => 'First question?', 'recitation_text' => SECRET_ONE]);
    $this->second = Unit::factory()->for($section)->for($this->user)->create(['position' => 2, 'prompt' => 'Second question?', 'recitation_text' => SECRET_TWO]);
});

function audioUpload(): UploadedFile
{
    return UploadedFile::fake()->create('recitation.webm', 10, 'audio/webm');
}

function postRecitation(string $route, array $data = [], ?RecitationSession $session = null): TestResponse
{
    $url = $session === null ? route("recitations.{$route}") : route("recitations.{$route}", $session);

    return test()->post($url, $data, ['Accept' => 'application/json']);
}

function startSession(array $unitIds): RecitationSession
{
    return RecitationSession::findOrFail(postRecitation('store', ['unit_ids' => $unitIds])->assertCreated()->json('id'));
}

// 6.1 Start.

test('starting returns prompts but never the target text', function () {
    $response = postRecitation('store', ['unit_ids' => [$this->second->id, $this->first->id]])->assertCreated();

    $response->assertJsonPath('prompts.0.prompt', 'First question?')
        ->assertJsonPath('prompts.1.prompt', 'Second question?')
        ->assertJsonPath('strictness', 'standard')
        ->assertJsonPath('threshold', 95);

    expect($response->getContent())->not->toContain('loved')->not->toContain('begotten');
});

test('a scripture session uses the reference as its prompt', function () {
    $kjv = Translation::factory()->create(['code' => 'KJV']);
    $unit = Unit::factory()->scripture(Book::John, 11, 35, $kjv)->for($this->user)->create();
    $verse = new Verse;
    $verse->forceFill(['translation_id' => $kjv->id, 'book' => Book::John, 'chapter' => 11, 'verse' => 35, 'text' => 'Jesus wept.'])->save();

    $response = postRecitation('store', ['unit_ids' => [$unit->id]])->assertCreated();

    $response->assertJsonPath('title', 'John 11:35');
    expect($response->getContent())->not->toContain('wept');
});

test('a session can not span chapters', function () {
    $kjv = Translation::factory()->create();
    $a = Unit::factory()->scripture(Book::John, 3, 16, $kjv)->for($this->user)->create();
    $b = Unit::factory()->scripture(Book::John, 4, 1, $kjv)->for($this->user)->create();

    postRecitation('store', ['unit_ids' => [$a->id, $b->id]])->assertUnprocessable()->assertJsonValidationErrors('unit_ids');
});

test('other users’ items can not be practiced', function () {
    $other = Unit::factory()->create();

    postRecitation('store', ['unit_ids' => [$other->id]])->assertUnprocessable();
    postRecitation('store', ['passage_id' => Passage::factory()->create()->id])->assertUnprocessable();
    postRecitation('store', ['unit_ids' => [$this->first->id], 'collection_id' => Collection::factory()->create()->id])->assertUnprocessable();
});

test('a collection’s settings apply when practicing from it', function () {
    $collection = Collection::factory()->for($this->user)->create(['strictness' => Strictness::Verbatim, 'threshold' => 80]);

    postRecitation('store', ['unit_ids' => [$this->first->id], 'collection_id' => $collection->id])
        ->assertJsonPath('strictness', 'verbatim')
        ->assertJsonPath('threshold', 80);
});

test('guests are turned away', function () {
    auth()->logout();

    postRecitation('store', ['unit_ids' => [1]])->assertUnauthorized();
});

test('other users’ sessions look like they do not exist', function () {
    $session = startSession([$this->first->id]);
    $this->actingAs(User::factory()->create());

    postRecitation('hint', [], $session)->assertNotFound();
    postRecitation('stream', [], $session)->assertNotFound();
    postRecitation('live', ['transcript' => 'for god'], $session)->assertNotFound();
    postRecitation('finish', ['audio' => audioUpload()], $session)->assertNotFound();
});

// 6.2 Hints.

test('hints reveal one word at a time, in order', function () {
    $session = startSession([$this->first->id]);

    postRecitation('hint', [], $session)->assertOk()->assertExactJson(['word' => 'For']);
    postRecitation('hint', [], $session)->assertOk()->assertExactJson(['word' => 'God']);

    expect($session->fresh()->hinted)->toBe([0, 1]);
});

test('a hint gives the word after where the user has reached', function () {
    $session = startSession([$this->first->id]);
    postRecitation('live', ['transcript' => 'for god so'], $session)->assertOk();

    postRecitation('hint', [], $session)->assertExactJson(['word' => 'loved']);
});

test('with live feedback off, a hint can use the audio so far', function () {
    $session = startSession([$this->first->id]);
    $this->transcriber->push('for god so loved');

    postRecitation('hint', ['audio' => audioUpload()], $session)->assertExactJson(['word' => 'the']);
});

test('transcribing audio for a hint uses the daily allowance, and stops when it is gone', function () {
    config(['tefillin.daily_transcription_minutes' => 1]);
    $session = startSession([$this->first->id]);

    $this->transcriber->push('For God so loved', 60.0);
    postRecitation('hint', ['audio' => audioUpload()], $session)->assertExactJson(['word' => 'the']);

    expect(TranscriptionUsage::sole()->seconds)->toBe(60.0);

    postRecitation('hint', ['audio' => audioUpload()], $session)->assertExactJson(['word' => 'world']);

    expect($this->transcriber->calls())->toHaveCount(1);
});

test('a hint still works if its audio can not be transcribed', function () {
    $session = startSession([$this->first->id]);
    $this->transcriber->pushFailure();

    postRecitation('hint', ['audio' => audioUpload()], $session)->assertExactJson(['word' => 'For']);
});

test('hints run out at the end of the text', function () {
    $session = startSession([$this->first->id]);
    postRecitation('live', ['transcript' => SECRET_ONE], $session);

    postRecitation('hint', [], $session)->assertExactJson(['word' => null]);
});

test('hinted words count as missed in the final grade', function () {
    $session = startSession([$this->first->id]);
    postRecitation('hint', [], $session);
    $this->transcriber->push(SECRET_ONE);

    postRecitation('finish', ['audio' => audioUpload()], $session)
        ->assertOk()
        ->assertJsonPath('units.0.errors', 1)
        ->assertJsonPath('units.0.words.0.status', 'hinted');
});

// 6.3 Live.

test('the browser gets a stream URL from the transcriber, never our key', function () {
    $session = startSession([$this->first->id]);
    $transcriber = Mockery::mock(Transcriber::class);
    $transcriber->shouldReceive('streamUrl')->once()->andReturn('wss://stream.test/ws?token=single-use');
    $this->app->instance(Transcriber::class, $transcriber);

    postRecitation('stream', [], $session)->assertOk()->assertExactJson(['url' => 'wss://stream.test/ws?token=single-use']);
});

test('with the fake transcriber there is no stream, so the browser sends typed text', function () {
    $session = startSession([$this->first->id]);

    postRecitation('stream', [], $session)->assertOk()->assertExactJson(['url' => null]);
});

test('a stream that can not be opened pauses live feedback', function () {
    $session = startSession([$this->first->id]);
    $transcriber = Mockery::mock(Transcriber::class);
    $transcriber->shouldReceive('streamUrl')->andThrow(new TranscriptionFailed('No realtime.'));
    $this->app->instance(Transcriber::class, $transcriber);

    postRecitation('stream', [], $session)
        ->assertServiceUnavailable()
        ->assertJsonPath('error', 'live_unavailable');
});

test('live feedback judges words as said, and never reveals the target', function () {
    $session = startSession([$this->first->id, $this->second->id]);

    $response = postRecitation('live', ['transcript' => 'For God so lived world'], $session)->assertOk();

    expect($response->json('judgments'))->toBe([
        ['status' => 'correct', 'text' => 'For'],
        ['status' => 'correct', 'text' => 'God'],
        ['status' => 'correct', 'text' => 'so'],
        ['status' => 'wrong', 'text' => 'lived'],
        ['status' => 'correct', 'text' => 'world'],
    ])->and($response->json('reached_end'))->toBeFalse();

    expect($response->getContent())->not->toContain('loved')->not->toContain('begotten')->not->toContain('gave');
});

test('nothing said yet has nothing to judge', function () {
    $session = startSession([$this->first->id]);

    postRecitation('live', ['transcript' => ''], $session)->assertOk()->assertExactJson(['judgments' => [], 'reached_end' => false]);
});

test('skips are a single wordless marker however many words they cover', function () {
    $session = startSession([$this->first->id]);

    $response = postRecitation('live', ['transcript' => 'for world'], $session);

    expect($response->json('judgments'))->toBe([
        ['status' => 'correct', 'text' => 'for'],
        ['status' => 'skipped'],
        ['status' => 'correct', 'text' => 'world'],
    ]);
    expect($response->getContent())->not->toContain('loved')->not->toContain('God');
});

test('forgiven extras are marked ignored', function () {
    $session = startSession([$this->first->id]);

    $statuses = array_column(postRecitation('live', ['transcript' => 'for god for god so'], $session)->json('judgments'), 'status');

    expect($statuses)->toContain('ignored')->not->toContain('wrong');
});

test('reaching the end is reported so the browser can auto-end', function () {
    $session = startSession([$this->first->id]);

    postRecitation('live', ['transcript' => SECRET_ONE], $session)->assertJsonPath('reached_end', true);
});

test('live requests do not transcribe, grade, schedule, or use the quota', function () {
    $session = startSession([$this->first->id]);

    postRecitation('live', ['transcript' => SECRET_ONE], $session)->assertOk();

    expect($this->transcriber->calls())->toBe([])
        ->and(Attempt::count())->toBe(0)
        ->and(ReviewState::count())->toBe(0)
        ->and(TranscriptionUsage::count())->toBe(0);
});

test('a live request needs a transcript', function () {
    $session = startSession([$this->first->id]);

    postRecitation('live', [], $session)->assertUnprocessable();
    postRecitation('live', ['transcript' => str_repeat('a', 20001)], $session)->assertUnprocessable();
});

test('non-audio uploads are rejected', function () {
    $session = startSession([$this->first->id]);

    postRecitation('finish', ['audio' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')], $session)->assertUnprocessable();
    postRecitation('finish', [], $session)->assertUnprocessable();
});

test('each browser’s audio format is accepted', function (string $name, string $mime) {
    $session = startSession([$this->first->id]);

    postRecitation('finish', ['audio' => UploadedFile::fake()->create($name, 10, $mime)], $session)->assertOk();
})->with([
    ['r.webm', 'audio/webm'],
    ['r.webm', 'video/webm'],
    ['r.ogg', 'audio/ogg'],
    ['r.mp4', 'audio/mp4'],
    ['r.mp4', 'video/mp4'],
]);

// 6.4 Finish.

test('finishing grades, schedules, records the attempt, and returns results', function () {
    $session = startSession([$this->first->id]);
    $this->transcriber->push(SECRET_ONE, 12.5);

    postRecitation('finish', ['audio' => audioUpload()], $session)
        ->assertOk()
        ->assertJsonPath('passage', null)
        ->assertJsonPath('units.0.grade', Grade::Easy->value)
        ->assertJsonPath('units.0.accuracy', 100)
        ->assertJsonPath('units.0.label', 'First question?')
        ->assertJsonPath('units.0.words.3.target', 'loved')
        ->assertJsonPath('units.0.next_due_on', $this->first->fresh()->reviewState->due_on)
        ->assertJsonPath('usage.used_seconds', 12.5);

    $attempt = Attempt::sole();

    expect($attempt->transcript)->toBe(SECRET_ONE)
        ->and($attempt->target_text)->toBe(SECRET_ONE)
        ->and($this->first->fresh()->reviewState->reviews)->toBe(1)
        ->and($session->fresh()->isCompleted())->toBeTrue();
});

test('a run grades each unit on its own', function () {
    $session = startSession([$this->first->id, $this->second->id]);
    $this->transcriber->push(SECRET_ONE);

    $response = postRecitation('finish', ['audio' => audioUpload()], $session)->assertOk();

    expect(array_column($response->json('units'), 'grade'))->toBe(['easy', 'again'])
        ->and($response->json('units.1.skipped'))->toBeTrue()
        ->and(Attempt::count())->toBe(2);
});

test('a passage review grades the passage and every unit', function () {
    $passage = Passage::factory()->for($this->user)->create(['translation_id' => null, 'book' => null, 'chapter' => null, 'start_verse' => null, 'end_verse' => null, 'section_id' => $this->first->section_id]);
    $passage->units()->attach([$this->first->id => ['position' => 1], $this->second->id => ['position' => 2]]);

    $id = postRecitation('store', ['passage_id' => $passage->id])->assertCreated()->assertJsonPath('title', 'Part one')->json('id');
    $this->transcriber->push(SECRET_TWO.' '.SECRET_ONE);

    $response = postRecitation('finish', ['audio' => audioUpload()], RecitationSession::findOrFail($id))->assertOk();

    expect($response->json('passage.label'))->toBe('Part one')
        ->and(array_column($response->json('units'), 'grade'))->toBe(['easy', 'easy'])
        ->and(array_column($response->json('units'), 'out_of_order'))->toContain(true)
        ->and($response->json('passage.grade'))->toBe('again')
        ->and($passage->fresh()->reviewState)->not->toBeNull()
        ->and($this->first->fresh()->reviewState)->not->toBeNull();
});

test('a transcription failure is never graded, and the recording can be resubmitted', function () {
    $session = startSession([$this->first->id]);
    $this->transcriber->pushFailure();

    postRecitation('finish', ['audio' => audioUpload()], $session)
        ->assertServiceUnavailable()
        ->assertJsonPath('error', 'transcription_failed');

    expect(Attempt::count())->toBe(0)
        ->and(ReviewState::count())->toBe(0)
        ->and(TranscriptionUsage::count())->toBe(0)
        ->and($session->fresh()->isCompleted())->toBeFalse();

    $this->transcriber->push(SECRET_ONE);

    postRecitation('finish', ['audio' => audioUpload()], $session)->assertOk()->assertJsonPath('units.0.grade', 'easy');
});

test('retrying after a lost response returns the same results without regrading or recharging', function () {
    $session = startSession([$this->first->id]);
    $this->transcriber->push(SECRET_ONE, 10.0);

    $first = postRecitation('finish', ['audio' => audioUpload()], $session)->assertOk()->json();
    $second = postRecitation('finish', ['audio' => audioUpload()], $session)->assertOk()->json();

    expect($second)->toBe($first)
        ->and(Attempt::count())->toBe(1)
        ->and($this->first->fresh()->reviewState->reviews)->toBe(1)
        ->and(TranscriptionUsage::sole()->seconds)->toBe(10.0)
        ->and(count($this->transcriber->calls()))->toBe(1);
});

test('a finished session takes no more hints or live text, and opens no stream', function () {
    $session = startSession([$this->first->id]);
    postRecitation('finish', ['audio' => audioUpload()], $session)->assertOk();

    postRecitation('hint', [], $session)->assertConflict();
    postRecitation('stream', [], $session)->assertConflict();
    postRecitation('live', ['transcript' => SECRET_ONE], $session)->assertConflict();
});

// Whisper's prompt.

test('Whisper gets only sorted vocabulary, never the passage', function () {
    $text = 'And Melchizedek king of Salem brought forth bread: and thou art blessed.';
    $this->first->update(['recitation_text' => $text]);
    $session = startSession([$this->first->id]);

    postRecitation('finish', ['audio' => audioUpload()], $session);

    expect($this->transcriber->calls()[0]['vocabulary'])->toBe(['Melchizedek', 'Salem', 'art', 'thou']);
});

test('vocabulary skips ordinary capitalized sentence starts', function () {
    expect(Vocabulary::from(['Blessed are the meek. Blessed are they.']))->toBe([]);
});

// 6.5 Quota.

test('starting is blocked once the allowance is used', function () {
    config(['tefillin.daily_transcription_minutes' => 1]);
    $this->travelTo(now('America/Chicago')->setTime(12, 0));

    $session = startSession([$this->first->id]);
    $this->transcriber->push(SECRET_ONE, 60.0);
    postRecitation('finish', ['audio' => audioUpload()], $session)->assertOk()->assertJsonPath('usage.exhausted', true);

    postRecitation('store', ['unit_ids' => [$this->first->id]])
        ->assertForbidden()
        ->assertJsonPath('error', 'quota_exhausted')
        ->assertJsonPath('usage.used_seconds', 60);
});

test('the allowance resets at the next practice day', function () {
    config(['tefillin.daily_transcription_minutes' => 1]);
    $this->travelTo(now('America/Chicago')->setTime(12, 0));
    $session = startSession([$this->first->id]);
    $this->transcriber->push(SECRET_ONE, 60.0);
    postRecitation('finish', ['audio' => audioUpload()], $session);

    $this->travelTo(now('America/Chicago')->addDay()->setTime(3, 59));
    postRecitation('store', ['unit_ids' => [$this->first->id]])->assertForbidden();

    $this->travelTo(now('America/Chicago')->setTime(4, 0));
    postRecitation('store', ['unit_ids' => [$this->first->id]])->assertCreated();
});

test('a recitation under way can finish even if it runs over', function () {
    config(['tefillin.daily_transcription_minutes' => 1]);
    $session = startSession([$this->first->id]);
    $this->transcriber->push(SECRET_ONE, 500.0);

    postRecitation('finish', ['audio' => audioUpload()], $session)->assertOk()->assertJsonPath('usage.used_seconds', 500);
});

// Rate limits.

test('transcription endpoints are rate-limited per user', function () {
    $session = startSession([$this->first->id]);

    foreach (range(1, 300) as $i) {
        postRecitation('live', ['transcript' => 'for'], $session)->assertOk();
    }

    postRecitation('live', ['transcript' => 'for'], $session)->assertTooManyRequests();

    $this->actingAs($other = User::factory()->create());
    $unit = Unit::factory()->for(Section::factory()->for(Document::factory()->for($other)))->for($other)->create();
    $otherSession = startSession([$unit->id]);
    postRecitation('live', ['transcript' => 'for'], $otherSession)->assertOk();
});

// ESV.

test('ESV text is cached during a recitation, not refetched, stored, or kept afterward', function () {
    $client = new class extends FakeEsvClient
    {
        public int $requests = 0;

        public function verses(string $book, int $chapter, int $from, int $to): array
        {
            $this->requests++;

            return parent::verses($book, $chapter, $from, $to);
        }
    };
    $this->app->instance(EsvClient::class, $client);

    $unit = Unit::factory()->scripture(Book::Romans, 8, 28, Translation::esv())->for($this->user)->create();
    $response = postRecitation('store', ['unit_ids' => [$unit->id]])->assertCreated()->assertJsonPath('is_esv', true);
    $session = RecitationSession::findOrFail($response->json('id'));

    postRecitation('live', ['transcript' => 'placeholder'], $session);
    postRecitation('hint', [], $session);

    $key = "recitation-text:{$session->id}";

    expect($client->requests)->toBe(1)
        ->and(Cache::store('array')->has($key))->toBeTrue()
        ->and(json_encode($session->fresh()->toArray()))->not->toContain('Placeholder');

    $this->transcriber->push('placeholder text for romans chapter 8 verse 28');
    postRecitation('finish', ['audio' => audioUpload()], $session)->assertOk()->assertJsonPath('is_esv', true);

    expect(Cache::store('array')->has($key))->toBeFalse()
        ->and(Attempt::sole()->target_text)->toBeNull();
});

test('an ESV outage at start is reported clearly', function () {
    $this->mock(EsvClient::class)->shouldReceive('verses')->andThrow(new EsvRequestFailed('down'));
    $unit = Unit::factory()->scripture(Book::Romans, 8, 28, Translation::esv())->for($this->user)->create();

    postRecitation('store', ['unit_ids' => [$unit->id]])
        ->assertServiceUnavailable()
        ->assertJsonPath('error', 'esv_unavailable');
});

test('text that is missing is explained, and leaves no session behind', function () {
    $unit = Unit::factory()->scripture(Book::John, 3, 16, Translation::factory()->create())->for($this->user)->create();

    postRecitation('store', ['unit_ids' => [$unit->id]])
        ->assertUnprocessable()
        ->assertJsonPath('error', 'text_missing')
        ->assertJsonPath('message', 'This can’t be recited. No text found for John 3:16.');

    expect(RecitationSession::count())->toBe(0);
});

// Cleanup.

test('old sessions are pruned', function () {
    startSession([$this->first->id]);
    $this->travel(2)->days();
    $recent = startSession([$this->first->id]);

    $this->artisan('model:prune', ['--model' => [RecitationSession::class]])->assertSuccessful();

    expect(RecitationSession::pluck('id')->all())->toBe([$recent->id]);
});

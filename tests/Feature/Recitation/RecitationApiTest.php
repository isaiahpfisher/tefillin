<?php

use App\Bible\Book;
use App\Enums\Grade;
use App\Enums\GradingMode;
use App\Grading\Judge\RecitationJudge;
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
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

const SECRET_ONE = 'For God so loved the world';
const SECRET_TWO = 'that he gave his only begotten Son';

beforeEach(function () {
    $this->user = User::factory()->create(['timezone' => 'America/Chicago']);
    $this->actingAs($this->user);

    $this->transcriber = new FakeTranscriber;
    $this->app->instance(Transcriber::class, $this->transcriber);
    $this->judge = app(RecitationJudge::class);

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

test('starting returns the session and passing score, never the target text', function () {
    $response = postRecitation('store', ['unit_ids' => [$this->second->id, $this->first->id]])->assertCreated();

    expect(array_keys($response->json()))->toBe(['id', 'threshold'])
        ->and($response->json('threshold'))->toBe(85)
        ->and(RecitationSession::sole()->unit_ids)->toBe([$this->first->id, $this->second->id]);

    expect($response->getContent())->not->toContain('loved')->not->toContain('begotten');
});

test('a session is graded against the user’s passing score', function () {
    $this->user->update(['threshold' => 70]);

    postRecitation('store', ['unit_ids' => [$this->first->id]])->assertJsonPath('threshold', 70);

    expect(RecitationSession::sole()->threshold)->toBe(70);
});

test('a scripture session uses the reference as its prompt', function () {
    $kjv = Translation::factory()->create(['code' => 'KJV']);
    $unit = Unit::factory()->scripture(Book::John, 11, 35, $kjv)->for($this->user)->create();
    $verse = new Verse;
    $verse->forceFill(['translation_id' => $kjv->id, 'book' => Book::John, 'chapter' => 11, 'verse' => 35, 'text' => 'Jesus wept.'])->save();

    $response = postRecitation('store', ['unit_ids' => [$unit->id]])->assertCreated();
    expect($response->getContent())->not->toContain('wept');

    $page = $this->get(route('recitations.create', ['units' => [$unit->id]]))
        ->assertInertia(fn (Assert $page) => $page->where('title', 'John 11:35')->where('cards', []));
    expect($page->getContent())->not->toContain('wept');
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
    postRecitation('store', ['unit_ids' => [$this->first->id, $other->id]])->assertUnprocessable();
    postRecitation('store', [])->assertUnprocessable()->assertJsonValidationErrors('unit_ids');

    expect(RecitationSession::count())->toBe(0);
});

test('a session can not span sections', function () {
    $section = Section::factory()->for(Document::factory()->for($this->user))->create();
    $elsewhere = Unit::factory()->for($section)->for($this->user)->create(['position' => 1]);

    postRecitation('store', ['unit_ids' => [$this->first->id, $elsewhere->id]])->assertUnprocessable()->assertJsonValidationErrors('unit_ids');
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

test('hinted words are recorded and cost points in the final grade', function () {
    $session = startSession([$this->first->id]);
    postRecitation('hint', [], $session);
    $this->transcriber->push(SECRET_ONE);

    // One of six words: 100 - 100/6.
    postRecitation('finish', ['audio' => audioUpload()], $session)
        ->assertOk()
        ->assertJsonPath('units.0.hinted', ['For'])
        ->assertJsonPath('units.0.score', 83)
        ->assertJsonPath('units.0.grade', 'again');

    expect(Attempt::sole()->hinted)->toBe(['For']);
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

test('live feedback reports only how far the user has got, and never reveals the target', function () {
    $session = startSession([$this->first->id, $this->second->id]);

    // Six of the thirteen words, with one misheard.
    $response = postRecitation('live', ['transcript' => 'For God so lived world'], $session)->assertOk();

    expect($response->json())->toEqual(['progress' => 0.462, 'reached_end' => false])
        ->and($session->fresh()->position)->toBe(6);

    expect($response->getContent())->not->toContain('loved')->not->toContain('begotten')->not->toContain('gave');
});

test('nothing said yet has made no progress', function () {
    $session = startSession([$this->first->id]);

    expect(postRecitation('live', ['transcript' => ''], $session)->assertOk()->json())
        ->toEqual(['progress' => 0, 'reached_end' => false]);
});

test('skipped words still move the user on to where they are', function () {
    $session = startSession([$this->first->id, $this->second->id]);

    $response = postRecitation('live', ['transcript' => 'for god world that he'], $session);

    expect($response->json('progress'))->toEqual(round(8 / 13, 3))
        ->and($response->getContent())->not->toContain('loved');
});

test('repeating words does not jump ahead', function () {
    $session = startSession([$this->first->id]);

    expect(postRecitation('live', ['transcript' => 'for god for god so'], $session)->json())
        ->toEqual(['progress' => 0.5, 'reached_end' => false]);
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
        ->assertJsonPath('score', 100)
        ->assertJsonPath('grade', Grade::Easy->value)
        ->assertJsonPath('threshold', 85)
        ->assertJsonPath('units.0.grade', Grade::Easy->value)
        ->assertJsonPath('units.0.score', 100)
        ->assertJsonPath('units.0.label', 'First question?')
        ->assertJsonPath('units.0.text', SECRET_ONE)
        // Word for word keeps what was said as it was transcribed.
        ->assertJsonPath('units.0.said', SECRET_ONE)
        ->assertJsonPath('units.0.skipped', false)
        ->assertJsonPath('units.0.next_due_on', $this->first->fresh()->reviewState->due_on)
        ->assertJsonPath('usage.used_seconds', 12.5);

    $attempt = Attempt::sole();

    expect($attempt->transcript)->toBe(SECRET_ONE)
        ->and($attempt->target_text)->toBe(SECRET_ONE)
        ->and($attempt->threshold)->toBe(85)
        ->and($attempt->grade)->toBe(Grade::Easy)
        ->and($session->fresh()->transcript)->toBeNull()
        ->and($this->first->fresh()->reviewState->reviews)->toBe(1)
        ->and($session->fresh()->isCompleted())->toBeTrue();
});

test('a run grades each unit on its own', function () {
    $session = startSession([$this->first->id, $this->second->id]);
    $this->transcriber->push(SECRET_ONE);

    $response = postRecitation('finish', ['audio' => audioUpload()], $session)->assertOk();

    expect(array_column($response->json('units'), 'grade'))->toBe(['easy', 'again'])
        ->and(array_column($response->json('units'), 'skipped'))->toBe([false, true])
        ->and(Attempt::count())->toBe(2)
        ->and($this->first->fresh()->reviewState->reviews)->toBe(1)
        ->and($this->second->fresh()->reviewState->reviews)->toBe(1);
});

test('a transcription failure is never graded, and the recording can be resubmitted', function () {
    // In Meaning mode, so the judge's calls show whether it was graded.
    $this->user->update(['grading_mode' => GradingMode::Meaning]);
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

    expect($this->judge->calls)->toHaveCount(1);
});

test('retrying after a lost response returns the same results without regrading or recharging', function () {
    $this->user->update(['grading_mode' => GradingMode::Meaning]);
    $session = startSession([$this->first->id]);
    $this->transcriber->push(SECRET_ONE, 10.0);

    $first = postRecitation('finish', ['audio' => audioUpload()], $session)->assertOk()->json();
    $second = postRecitation('finish', ['audio' => audioUpload()], $session)->assertOk()->json();

    expect($second)->toBe($first)
        ->and(Attempt::count())->toBe(1)
        ->and($this->first->fresh()->reviewState->reviews)->toBe(1)
        ->and(TranscriptionUsage::sole()->seconds)->toBe(10.0)
        ->and(count($this->transcriber->calls()))->toBe(1)
        ->and($this->judge->calls)->toHaveCount(1);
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
    $session = startSession([$unit->id]);

    postRecitation('live', ['transcript' => 'placeholder'], $session);
    postRecitation('hint', [], $session);

    $key = "recitation-text:{$session->id}";

    expect($client->requests)->toBe(1)
        ->and(Cache::store('array')->has($key))->toBeTrue()
        ->and(json_encode($session->fresh()->toArray()))->not->toContain('Placeholder');

    $this->transcriber->push('placeholder text for romans chapter 8 verse 28');
    postRecitation('finish', ['audio' => audioUpload()], $session)->assertOk()->assertJsonPath('is_esv', true);

    expect(Cache::store('array')->has($key))->toBeFalse()
        ->and(Cache::store('array')->get('recitation-text:esv-verses'))->not->toHaveKey($key)
        ->and(Attempt::sole()->target_text)->toBeNull();
});

test('no more than 500 ESV verses are cached at once, across every recitation', function () {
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
    $ledger = 'recitation-text:esv-verses';
    Cache::store('array')->put($ledger, [
        'recitation-text:old' => ['verses' => 400, 'until' => now()->subMinute()->getTimestamp()],
        'recitation-text:other' => ['verses' => 500, 'until' => now()->addHour()->getTimestamp()],
    ], 3600);

    $unit = Unit::factory()->scripture(Book::Romans, 8, 28, Translation::esv())->for($this->user)->create();
    $session = startSession([$unit->id]);

    postRecitation('live', ['transcript' => 'placeholder'], $session)->assertOk();

    expect($client->requests)->toBe(2)
        ->and(Cache::store('array')->has("recitation-text:{$session->id}"))->toBeFalse();

    Cache::store('array')->forget($ledger);
    postRecitation('live', ['transcript' => 'placeholder text'], $session)->assertOk();
    postRecitation('hint', [], $session)->assertOk();

    expect($client->requests)->toBe(3)
        ->and(Cache::store('array')->get($ledger))->toHaveKey("recitation-text:{$session->id}");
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

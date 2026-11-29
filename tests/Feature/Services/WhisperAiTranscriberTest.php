<?php

use App\Services\Transcription\TranscriptionFailed;
use App\Services\Transcription\WhisperAiTranscriber;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Sleep::fake(syncWithCarbon: true);
});

function whisperAi(int $timeout = 30): WhisperAiTranscriber
{
    return new WhisperAiTranscriber('wai_test', 'https://whisperai.test/v1/', $timeout);
}

function whisperAiRecording(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('recitation.webm', 'fake-audio-bytes');
}

/**
 * @param  list<array<string, mixed>>  $polls
 */
function fakeWhisperAi(array $polls, array $created = ['id' => 'tr_1', 'status' => 'queued']): void
{
    $sequence = Http::sequence();

    foreach ($polls as $poll) {
        $sequence->push($poll);
    }

    Http::fake([
        'whisperai.test/v1/upload' => Http::response(['upload_url' => 'https://cdn.whisperai.test/u/abc']),
        'whisperai.test/v1/transcript' => Http::response($created),
        'whisperai.test/v1/transcript/tr_1' => fn (Request $request) => $request->method() === 'DELETE'
            ? Http::response(['id' => 'tr_1', 'status' => 'deleted'])
            : $sequence($request),
    ]);
}

test('it uploads, starts a job, polls until done, then deletes the transcript', function () {
    fakeWhisperAi([
        ['id' => 'tr_1', 'status' => 'processing'],
        ['id' => 'tr_1', 'status' => 'completed', 'text' => ' For God so loved the world ', 'audio_duration' => 4.2],
    ]);

    $transcript = whisperAi()->transcribe(whisperAiRecording(), ['Nicodemus']);

    expect($transcript->text)->toBe('For God so loved the world')
        ->and($transcript->durationSeconds)->toBe(4.2);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://whisperai.test/v1/upload'
        && $request->method() === 'POST'
        && $request->hasHeader('Authorization', 'wai_test')
        && $request->hasHeader('Content-Type', 'application/octet-stream')
        && $request->body() === 'fake-audio-bytes');

    Http::assertSent(fn (Request $request) => $request->url() === 'https://whisperai.test/v1/transcript'
        && $request->method() === 'POST'
        && $request['audio_url'] === 'https://cdn.whisperai.test/u/abc'
        && $request['language_code'] === 'en'
        && $request['keyterms_prompt'] === ['Nicodemus']);

    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && $request->url() === 'https://whisperai.test/v1/transcript/tr_1');
    Http::assertSentCount(5);
});

test('it sends no key terms when there is no vocabulary', function () {
    fakeWhisperAi([['id' => 'tr_1', 'status' => 'completed', 'text' => 'hi', 'audio_duration' => 1]]);

    whisperAi()->transcribe(whisperAiRecording());

    Http::assertSent(fn (Request $request) => $request->url() === 'https://whisperai.test/v1/transcript'
        && $request->method() === 'POST'
        && ! isset($request['keyterms_prompt']));
});

test('a job finished on creation needs no polling', function () {
    fakeWhisperAi([], ['id' => 'tr_1', 'status' => 'completed', 'text' => 'quick', 'audio_duration' => 1]);

    expect(whisperAi()->transcribe(whisperAiRecording())->text)->toBe('quick');

    Http::assertNotSent(fn (Request $request) => $request->method() === 'GET');
});

test('silence is an empty transcript, not a failure', function () {
    fakeWhisperAi([['id' => 'tr_1', 'status' => 'error', 'error_code' => 'no_speech_detected', 'audio_duration' => 3]]);

    $transcript = whisperAi()->transcribe(whisperAiRecording());

    expect($transcript->text)->toBe('')->and($transcript->durationSeconds)->toBe(3.0);
});

test('a failed job throws, and is still deleted', function () {
    fakeWhisperAi([['id' => 'tr_1', 'status' => 'error', 'error_code' => 'unsupported_file_type']]);

    expect(fn () => whisperAi()->transcribe(whisperAiRecording()))->toThrow(TranscriptionFailed::class, 'unsupported_file_type');

    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE');
});

test('a job that never finishes times out', function () {
    fakeWhisperAi(array_fill(0, 10, ['id' => 'tr_1', 'status' => 'processing']));

    expect(fn () => whisperAi(timeout: 3)->transcribe(whisperAiRecording()))->toThrow(TranscriptionFailed::class, 'too long');

    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE');
});

test('a rejected key or upload throws without revealing the key', function () {
    Http::fake(['*' => Http::response(['error' => 'Invalid API key'], 401)]);

    expect(fn () => whisperAi()->transcribe(whisperAiRecording()))
        ->toThrow(fn (TranscriptionFailed $e) => expect($e->getMessage())->toContain('HTTP 401')->not->toContain('wai_test'));
});

test('an unreachable service throws', function () {
    Http::fake(fn () => throw new ConnectionException('timeout'));

    whisperAi()->transcribe(whisperAiRecording());
})->throws(TranscriptionFailed::class, 'Could not reach');

test('a response missing what comes next throws', function () {
    Http::fake(['whisperai.test/v1/upload' => Http::response([])]);

    whisperAi()->transcribe(whisperAiRecording());
})->throws(TranscriptionFailed::class, 'no upload_url');

// Live feedback.

test('a stream URL carries a single-use token, never the key', function () {
    Http::fake(['whisperai.test/v1/realtime/token' => Http::response(['token' => 'tok_1', 'expires_in_seconds' => 600])]);

    $url = whisperAi()->streamUrl();

    expect($url)->toBe('wss://whisperai.test/v1/realtime/ws?token=tok_1&speech_model=whisperai-realtime-pro&sample_rate=16000&encoding=pcm_s16le')
        ->not->toContain('wai_test');

    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request->url() === 'https://whisperai.test/v1/realtime/token'
        && $request->header('Authorization') === ['wai_test']);
});

test('a stream URL can not be made without a token', function () {
    Http::fake(['whisperai.test/v1/realtime/token' => Http::response(['error' => 'Invalid API key'], 401)]);

    expect(fn () => whisperAi()->streamUrl())
        ->toThrow(fn (TranscriptionFailed $e) => expect($e->getMessage())->toContain('HTTP 401')->not->toContain('wai_test'));
});

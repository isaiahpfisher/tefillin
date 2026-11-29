<?php

use App\Services\Transcription\TranscriptionFailed;
use App\Services\Transcription\WhisperTranscriber;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

function whisper(): WhisperTranscriber
{
    return new WhisperTranscriber('test-key', 'https://whisper.test/v1/', 'whisper-1', 5);
}

function recording(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('recitation.webm', 'fake-audio-bytes');
}

test('it posts the recording and returns the transcript with its duration', function () {
    Http::fake([
        'whisper.test/*' => Http::response(['text' => ' For God so loved the world ', 'duration' => 4.2]),
    ]);

    $transcript = whisper()->transcribe(recording(), ['Nicodemus']);

    expect($transcript->text)->toBe('For God so loved the world')
        ->and($transcript->durationSeconds)->toBe(4.2);

    Http::assertSent(function (Request $request) {
        $fields = collect($request->data())->pluck('contents', 'name');

        return $request->url() === 'https://whisper.test/v1/audio/transcriptions'
            && $request->hasHeader('Authorization', 'Bearer test-key')
            && $request->hasFile('file', 'fake-audio-bytes', 'recitation.webm')
            && $fields['model'] === 'whisper-1'
            && $fields['response_format'] === 'verbose_json'
            && $fields['prompt'] === 'Nicodemus';
    });
});

test('it omits the prompt when there is no vocabulary', function () {
    Http::fake(['*' => Http::response(['text' => 'hi', 'duration' => 1])]);

    whisper()->transcribe(recording());

    Http::assertSent(fn (Request $request) => ! collect($request->data())->contains('name', 'prompt'));
});

test('it throws when the provider returns an error', function () {
    Http::fake(['*' => Http::response(['error' => 'bad'], 500)]);

    whisper()->transcribe(recording());
})->throws(TranscriptionFailed::class, 'HTTP 500');

test('it throws when the provider cannot be reached', function () {
    Http::fake(fn () => throw new ConnectionException('timeout'));

    whisper()->transcribe(recording());
})->throws(TranscriptionFailed::class, 'Could not reach');

test('it throws when the response has no text', function () {
    Http::fake(['*' => Http::response(['duration' => 2])]);

    whisper()->transcribe(recording());
})->throws(TranscriptionFailed::class, 'no text');

test('the OpenAI endpoint can not stream, so live feedback pauses', function () {
    (new WhisperTranscriber('sk-test', 'https://api.openai.test/v1', 'whisper-1', 30))->streamUrl();
})->throws(TranscriptionFailed::class, 'can’t stream');

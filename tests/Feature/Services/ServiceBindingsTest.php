<?php

use App\Services\Esv\EsvClient;
use App\Services\Esv\FakeEsvClient;
use App\Services\Esv\HttpEsvClient;
use App\Services\Transcription\FakeTranscriber;
use App\Services\Transcription\Transcriber;
use App\Services\Transcription\WhisperAiTranscriber;
use App\Services\Transcription\WhisperTranscriber;

test('fake drivers are used when configured', function () {
    config(['services.whisper.driver' => 'fake', 'services.esv.driver' => 'fake']);

    expect(app(Transcriber::class))->toBeInstanceOf(FakeTranscriber::class)
        ->and(app(EsvClient::class))->toBeInstanceOf(FakeEsvClient::class);
});

test('the fake transcriber is shared so tests can queue responses', function () {
    config(['services.whisper.driver' => 'fake']);

    expect(app(Transcriber::class))->toBe(app(Transcriber::class));
});

test('real drivers are used when configured with keys', function () {
    config([
        'services.whisper.driver' => 'openai',
        'services.whisper.key' => 'sk-test',
        'services.esv.driver' => 'api',
        'services.esv.key' => 'esv-test',
    ]);

    expect(app(Transcriber::class))->toBeInstanceOf(WhisperTranscriber::class)
        ->and(app(EsvClient::class))->toBeInstanceOf(HttpEsvClient::class);
});

test('a WhisperAI key uses the WhisperAI driver', function () {
    config(['services.whisper.driver' => 'whisperai', 'services.whisper.key' => 'wai_test']);

    expect(app(Transcriber::class))->toBeInstanceOf(WhisperAiTranscriber::class);
});

test('real drivers require a key', function (string $abstract, array $config) {
    config($config);

    app($abstract);
})->with([
    'whisper' => [Transcriber::class, ['services.whisper.driver' => 'openai', 'services.whisper.key' => null]],
    'esv' => [EsvClient::class, ['services.esv.driver' => 'api', 'services.esv.key' => '']],
])->throws(RuntimeException::class, 'key must be set');

test('fake drivers refuse to resolve in production', function (string $abstract) {
    config(['services.whisper.driver' => 'fake', 'services.esv.driver' => 'fake']);
    app()->detectEnvironment(fn () => 'production');

    app($abstract);
})->with([Transcriber::class, EsvClient::class])
    ->throws(RuntimeException::class, 'cannot be used in production');

test('unknown drivers are rejected', function () {
    config(['services.whisper.driver' => 'carrier-pigeon']);

    app(Transcriber::class);
})->throws(InvalidArgumentException::class, 'carrier-pigeon');

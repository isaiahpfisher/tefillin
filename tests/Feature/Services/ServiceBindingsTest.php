<?php

use App\Grading\Judge\ClaudeJudge;
use App\Grading\Judge\CohereJudge;
use App\Grading\Judge\FakeJudge;
use App\Grading\Judge\RecitationJudge;
use App\Learning\ClaudeMemoryAidWriter;
use App\Learning\FakeMemoryAidWriter;
use App\Learning\MemoryAidWriter;
use App\Learning\NoMemoryAidWriter;
use App\Services\Esv\EsvClient;
use App\Services\Esv\FakeEsvClient;
use App\Services\Esv\HttpEsvClient;
use App\Services\Transcription\FakeTranscriber;
use App\Services\Transcription\Transcriber;
use App\Services\Transcription\WhisperAiTranscriber;
use App\Services\Transcription\WhisperTranscriber;

test('fake drivers are used when configured', function () {
    config(['services.whisper.driver' => 'fake', 'services.esv.driver' => 'fake', 'services.claude.driver' => 'fake']);

    expect(app(Transcriber::class))->toBeInstanceOf(FakeTranscriber::class)
        ->and(app(EsvClient::class))->toBeInstanceOf(FakeEsvClient::class)
        ->and(app(RecitationJudge::class))->toBeInstanceOf(FakeJudge::class)
        ->and(app(MemoryAidWriter::class))->toBeInstanceOf(FakeMemoryAidWriter::class);
});

test('the fake transcriber is shared so tests can queue responses', function () {
    config(['services.whisper.driver' => 'fake']);

    expect(app(Transcriber::class))->toBe(app(Transcriber::class));
});

test('the fake judge is shared so tests can queue verdicts', function () {
    config(['services.claude.driver' => 'fake']);

    expect(app(RecitationJudge::class))->toBe(app(RecitationJudge::class));
});

test('real drivers are used when configured with keys', function () {
    config([
        'services.whisper.driver' => 'openai',
        'services.whisper.key' => 'sk-test',
        'services.esv.driver' => 'api',
        'services.esv.key' => 'esv-test',
        'services.claude.driver' => 'claude',
        'services.claude.key' => 'sk-ant-test',
    ]);

    expect(app(Transcriber::class))->toBeInstanceOf(WhisperTranscriber::class)
        ->and(app(EsvClient::class))->toBeInstanceOf(HttpEsvClient::class)
        ->and(app(RecitationJudge::class))->toBeInstanceOf(ClaudeJudge::class)
        ->and(app(MemoryAidWriter::class))->toBeInstanceOf(ClaudeMemoryAidWriter::class);
});

test('the cohere driver grades with Cohere', function () {
    config(['services.claude.driver' => 'cohere', 'services.cohere.key' => 'co-test']);

    expect(app(RecitationJudge::class))->toBeInstanceOf(CohereJudge::class)
        ->and(app(MemoryAidWriter::class))->toBeInstanceOf(NoMemoryAidWriter::class);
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
    'claude' => [RecitationJudge::class, ['services.claude.driver' => 'claude', 'services.claude.key' => null]],
    'cohere' => [RecitationJudge::class, ['services.claude.driver' => 'cohere', 'services.cohere.key' => null]],
    'memory aids' => [MemoryAidWriter::class, ['services.claude.driver' => 'claude', 'services.claude.key' => null]],
])->throws(RuntimeException::class, 'key must be set');

test('fake drivers refuse to resolve in production', function (string $abstract) {
    config(['services.whisper.driver' => 'fake', 'services.esv.driver' => 'fake', 'services.claude.driver' => 'fake']);
    app()->detectEnvironment(fn () => 'production');

    app($abstract);
})->with([Transcriber::class, EsvClient::class, RecitationJudge::class, MemoryAidWriter::class])
    ->throws(RuntimeException::class, 'cannot be used in production');

test('unknown drivers are rejected', function (string $abstract, string $service) {
    config(["services.{$service}.driver" => 'carrier-pigeon']);

    app($abstract);
})->with([
    'whisper' => [Transcriber::class, 'whisper'],
    'claude' => [RecitationJudge::class, 'claude'],
    'memory aids' => [MemoryAidWriter::class, 'claude'],
])->throws(InvalidArgumentException::class, 'carrier-pigeon');

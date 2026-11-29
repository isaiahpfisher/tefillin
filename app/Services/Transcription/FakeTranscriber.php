<?php

namespace App\Services\Transcription;

use Symfony\Component\HttpFoundation\File\File;
use Throwable;

/**
 * Stand-in for Whisper when no API key is configured, and in tests.
 *
 * Queued responses are returned in order; once the queue is empty every
 * call returns the default transcript.
 */
class FakeTranscriber implements Transcriber
{
    /** @var list<Transcript|Throwable> */
    private array $queue = [];

    /** @var list<array{file: string, vocabulary: list<string>}> */
    private array $calls = [];

    public function __construct(
        private string $defaultText = 'This is a fake transcript.',
        private float $defaultDuration = 5.0,
    ) {}

    /**
     * Queue a transcript (or a failure) for the next call.
     */
    public function push(string|Transcript|Throwable $response, ?float $durationSeconds = null): static
    {
        $this->queue[] = is_string($response)
            ? new Transcript($response, $durationSeconds ?? $this->defaultDuration)
            : $response;

        return $this;
    }

    /**
     * Queue a transcription failure for the next call.
     */
    public function pushFailure(string $message = 'Fake transcription failure.'): static
    {
        return $this->push(new TranscriptionFailed($message));
    }

    public function transcribe(File $audio, array $vocabulary = []): Transcript
    {
        $this->calls[] = ['file' => $audio->getPathname(), 'vocabulary' => $vocabulary];

        $response = array_shift($this->queue)
            ?? new Transcript($this->defaultText, $this->defaultDuration);

        if ($response instanceof Throwable) {
            throw $response;
        }

        return $response;
    }

    /**
     * There's no fake stream; the browser sends the typed transcript instead.
     */
    public function streamUrl(): ?string
    {
        return null;
    }

    /**
     * @return list<array{file: string, vocabulary: list<string>}>
     */
    public function calls(): array
    {
        return $this->calls;
    }
}

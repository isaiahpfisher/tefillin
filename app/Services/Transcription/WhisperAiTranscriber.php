<?php

namespace App\Services\Transcription;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Symfony\Component\HttpFoundation\File\File;
use Throwable;

/**
 * WhisperAI (api.whisperai.com), which transcribes as a job: upload the audio,
 * start a transcript, then poll until it's done. The transcript is deleted
 * afterwards. WhisperAI keeps the uploaded audio itself and offers no way to
 * delete it (§5.9 asks that audio not be kept).
 *
 * Live audio goes over its realtime WebSocket instead, which the browser opens
 * with a single-use token minted here.
 */
class WhisperAiTranscriber implements Transcriber
{
    /** Seconds to wait for a realtime token; live feedback can't wait long. */
    private const TOKEN_TIMEOUT = 10;

    /**
     * @param  int  $timeout  Seconds for the whole job, from upload to result.
     */
    public function __construct(
        private string $apiKey,
        private string $baseUrl,
        private int $timeout,
        private float $pollSeconds = 1.0,
        private string $realtimeModel = 'whisperai-realtime-pro',
    ) {}

    /**
     * The token is single-use and expires after ten minutes, so the browser
     * asks for a fresh URL each time it connects.
     *
     * No vocabulary is passed: the browser can read the URL, and the words in
     * it would hint at what the passage says (§1.4).
     */
    public function streamUrl(): string
    {
        $response = $this->send(fn () => $this->request($this->now() + self::TOKEN_TIMEOUT)->post('realtime/token'));

        $query = http_build_query([
            'token' => $this->string($response, 'token'),
            'speech_model' => $this->realtimeModel,
            'sample_rate' => 16000,
            'encoding' => 'pcm_s16le',
        ]);

        return preg_replace('#^http#', 'ws', rtrim($this->baseUrl, '/')).'/realtime/ws?'.$query;
    }

    public function transcribe(File $audio, array $vocabulary = []): Transcript
    {
        $deadline = $this->now() + $this->timeout;

        $upload = $this->send(fn () => $this->request($deadline)
            ->withBody((string) file_get_contents($audio->getPathname()), 'application/octet-stream')
            ->post('upload'));

        $params = ['audio_url' => $this->string($upload, 'upload_url'), 'language_code' => 'en'];

        if ($vocabulary !== []) {
            $params['keyterms_prompt'] = $vocabulary;
        }

        $job = $this->send(fn () => $this->request($deadline)->asJson()->post('transcript', $params));
        $id = $this->string($job, 'id');

        try {
            while (! in_array($job->json('status'), ['completed', 'error'], true)) {
                if ($this->now() + $this->pollSeconds >= $deadline) {
                    throw new TranscriptionFailed('Transcription took too long.');
                }

                Sleep::for((int) ($this->pollSeconds * 1000))->milliseconds();
                $job = $this->send(fn () => $this->request($deadline)->get("transcript/{$id}"));
            }

            return $this->result($job);
        } finally {
            $this->forget($id);
        }
    }

    private function result(Response $job): Transcript
    {
        $duration = (float) $job->json('audio_duration', 0);

        // Silence is a recitation with nothing said, not a failure to transcribe.
        if ($job->json('status') === 'error') {
            if ($job->json('error_code') === 'no_speech_detected') {
                return new Transcript('', $duration);
            }

            throw new TranscriptionFailed('Transcription failed: '.($job->json('error_code') ?? 'unknown error').'.');
        }

        $text = $job->json('text');

        return new Transcript(is_string($text) ? trim($text) : '', $duration);
    }

    private function forget(string $id): void
    {
        try {
            $this->request($this->now() + 5)->delete("transcript/{$id}");
        } catch (Throwable) {
            // Cleanup is best effort; the transcript itself already arrived or failed.
        }
    }

    /**
     * Laravel's clock, so a faked Sleep moves it in tests.
     */
    private function now(): float
    {
        return (float) now()->format('U.u');
    }

    private function request(float $deadline): PendingRequest
    {
        return Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->withHeaders(['Authorization' => $this->apiKey])
            ->acceptJson()
            ->timeout(max(1, (int) ceil($deadline - $this->now())));
    }

    /**
     * @param  callable(): Response  $call
     */
    private function send(callable $call): Response
    {
        try {
            $response = $call();
        } catch (ConnectionException $e) {
            throw new TranscriptionFailed('Could not reach the transcription service.', previous: $e);
        }

        if ($response->failed()) {
            throw new TranscriptionFailed("Transcription service returned HTTP {$response->status()}.");
        }

        return $response;
    }

    private function string(Response $response, string $key): string
    {
        $value = $response->json($key);

        if (! is_string($value) || $value === '') {
            throw new TranscriptionFailed("Transcription service returned no {$key}.");
        }

        return $value;
    }
}

<?php

namespace App\Services\Transcription;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\File\File;

/**
 * Whisper via an OpenAI-compatible `/audio/transcriptions` endpoint.
 */
class WhisperTranscriber implements Transcriber
{
    public function __construct(
        private string $apiKey,
        private string $baseUrl,
        private string $model,
        private int $timeout,
    ) {}

    /**
     * The transcriptions endpoint only takes whole files, so live feedback
     * stays paused with this driver.
     */
    public function streamUrl(): ?string
    {
        throw new TranscriptionFailed('This transcription service can’t stream live audio.');
    }

    public function transcribe(File $audio, array $vocabulary = []): Transcript
    {
        $filename = $audio instanceof UploadedFile
            ? $audio->getClientOriginalName()
            : $audio->getFilename();

        $fields = [
            'model' => $this->model,
            'language' => 'en',
            'response_format' => 'verbose_json',
        ];

        if ($vocabulary !== []) {
            $fields['prompt'] = implode(', ', $vocabulary);
        }

        try {
            $response = Http::withToken($this->apiKey)
                ->timeout($this->timeout)
                ->attach('file', (string) file_get_contents($audio->getPathname()), $filename)
                ->post(rtrim($this->baseUrl, '/').'/audio/transcriptions', $fields);
        } catch (ConnectionException $e) {
            throw new TranscriptionFailed('Could not reach the transcription service.', previous: $e);
        }

        if ($response->failed()) {
            throw new TranscriptionFailed("Transcription service returned HTTP {$response->status()}.");
        }

        $text = $response->json('text');

        if (! is_string($text)) {
            throw new TranscriptionFailed('Transcription service returned no text.');
        }

        return new Transcript(trim($text), (float) $response->json('duration', 0));
    }
}

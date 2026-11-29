<?php

namespace App\Services\Transcription;

use Symfony\Component\HttpFoundation\File\File;

interface Transcriber
{
    /**
     * Transcribe a recording of the user reciting.
     *
     * The vocabulary may contain proper nouns and archaic words used to bias
     * recognition. It must never contain the target passage itself (§12).
     *
     * @param  list<string>  $vocabulary
     *
     * @throws TranscriptionFailed
     */
    public function transcribe(File $audio, array $vocabulary = []): Transcript;

    /**
     * A single-use WebSocket URL the browser can stream live audio to, as
     * 16 kHz mono 16-bit PCM, for live feedback (§5.9). It carries a short-lived
     * token, never our key. Null means there's nothing to stream to and the
     * browser types what it "said" instead, which only the fake allows.
     *
     * @throws TranscriptionFailed
     */
    public function streamUrl(): ?string;
}

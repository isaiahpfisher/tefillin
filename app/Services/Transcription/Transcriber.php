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
}

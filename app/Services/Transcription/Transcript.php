<?php

namespace App\Services\Transcription;

final readonly class Transcript
{
    public function __construct(
        public string $text,
        public float $durationSeconds,
    ) {}
}

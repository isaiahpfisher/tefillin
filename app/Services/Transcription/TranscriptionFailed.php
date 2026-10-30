<?php

namespace App\Services\Transcription;

use RuntimeException;

/**
 * The provider could not produce a transcript. Callers must treat this as a
 * service failure and never grade the attempt (§5.9).
 */
class TranscriptionFailed extends RuntimeException {}

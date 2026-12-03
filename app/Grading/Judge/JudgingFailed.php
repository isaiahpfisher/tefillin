<?php

namespace App\Grading\Judge;

use RuntimeException;

/**
 * The recitation couldn't be graded. Like a failed transcription, it must
 * never be scored as a memory mistake (§5.9), so nothing is recorded.
 */
class JudgingFailed extends RuntimeException {}

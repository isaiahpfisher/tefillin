<?php

namespace App\Grading\Meaning;

use RuntimeException;

/**
 * The meaning service couldn't score a recitation. Meaning mode then falls
 * back to the word result (§5.3).
 */
class SimilarityFailed extends RuntimeException {}

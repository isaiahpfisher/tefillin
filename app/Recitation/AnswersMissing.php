<?php

namespace App\Recitation;

use RuntimeException;

/**
 * Some answers the browser says were given haven't arrived. Grading without
 * them would count them as missed, so nothing is graded.
 */
class AnswersMissing extends RuntimeException {}

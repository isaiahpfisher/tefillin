<?php

namespace App\Finding;

use RuntimeException;

/**
 * Passages couldn't be found. The user can still type a reference.
 */
class FindingFailed extends RuntimeException {}

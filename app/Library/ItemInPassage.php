<?php

namespace App\Library;

use RuntimeException;

/**
 * A verse can't be archived or deleted alone while a passage still needs it.
 */
class ItemInPassage extends RuntimeException {}

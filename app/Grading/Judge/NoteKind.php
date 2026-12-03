<?php

namespace App\Grading\Judge;

/**
 * How what was said differs from the text at one place (§5.1).
 */
enum NoteKind: string
{
    case Changed = 'changed';
    case Missed = 'missed';
    case Added = 'added';
    case Moved = 'moved';
}

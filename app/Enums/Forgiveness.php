<?php

namespace App\Enums;

/**
 * Why a difference from the target was handled specially.
 */
enum Forgiveness: string
{
    /** Repeated words from starting over (§5.4). */
    case Restart = 'restart';

    /** A wrong word, then the right one. An error in Verbatim only (§5.4). */
    case SelfCorrection = 'self_correction';

    /** Dropped, swapped, or added in Standard mode (§5.3). */
    case FunctionWord = 'function_word';

    /** The user said the reference aloud (§6.2). */
    case Reference = 'reference';

    /** The user read the question aloud (§6.2). */
    case Prompt = 'prompt';
}

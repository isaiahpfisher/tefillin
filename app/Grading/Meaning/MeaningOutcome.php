<?php

namespace App\Grading\Meaning;

/**
 * What Meaning mode concluded about a unit or passage (§5.3).
 */
enum MeaningOutcome: string
{
    /** The words decided the grade: they were perfect, or passed and the meaning wouldn't raise it. */
    case NotNeeded = 'not_needed';

    /** The word check failed but every clause kept its meaning: graded on how much was kept. */
    case Passed = 'passed';

    /** The word check passed, and how much meaning was kept raised the grade. */
    case Raised = 'raised';

    /** Nothing changed the meaning, but too much of it was left out: the word grade stands. */
    case Incomplete = 'incomplete';

    /** At least one clause changed or lost its meaning: the word grade stands. */
    case Rejected = 'rejected';

    /** The word check passed with mistakes, but one of them dropped or added a negation: graded Again. */
    case Overturned = 'overturned';

    /** The meaning service couldn't be reached: the word grade stands. */
    case Unavailable = 'unavailable';

    /** Skipped or recited out of order, which meaning can't excuse. */
    case NotChecked = 'not_checked';
}

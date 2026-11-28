<?php

namespace App\Grading\Meaning;

/**
 * How one clause fared in Meaning mode (§5.3).
 */
enum ClauseStatus: string
{
    /** Close enough word for word; not scored. */
    case Fine = 'fine';

    /** Different wording, same meaning. */
    case Passed = 'passed';

    /** Scored below the threshold. */
    case Failed = 'failed';

    /** A hinted word is in it, so it wasn't recited from memory. */
    case Hinted = 'hinted';

    /** Too few of the unit's words were said for its meaning to be judged. */
    case LowOverlap = 'low_overlap';

    /** "not", "no", "never"… was dropped or added. */
    case Negation = 'negation';

    /** A name in the clause wasn't said. */
    case MissingName = 'missing_name';

    /** Needed scoring, but the meaning service couldn't be reached. */
    case Unscored = 'unscored';

    public function isRejection(): bool
    {
        return ! in_array($this, [self::Fine, self::Passed, self::Unscored], true);
    }
}

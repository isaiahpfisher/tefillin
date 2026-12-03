<?php

namespace App\Recitation;

use App\Grading\GradedRecitation;

/**
 * How far an interim transcript has got through the text, for the progress
 * line, auto-end and hints (§6.3). Only a position is used, never the words,
 * so nothing about the target is revealed.
 */
final class LiveFeedback
{
    /**
     * The target position the user has reached, for choosing the next hint.
     */
    public static function position(GradedRecitation $result): int
    {
        $reached = -1;

        foreach ($result->diffs as $diff) {
            if ($diff->targetIndex !== null && $diff->spoken !== null) {
                $reached = max($reached, $diff->targetIndex);
            }
        }

        return $reached + 1;
    }
}

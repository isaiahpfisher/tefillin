<?php

namespace App\Recitation;

use App\Enums\WordStatus;
use App\Grading\GradedRecitation;
use App\Grading\WordDiff;

/**
 * Turns a graded interim transcript into judgments for the live display
 * (§6.3). This is the only grading data sent during a recitation, so it must
 * never reveal the target: words are always as the user said them, a skip is
 * one wordless marker however many words it covers, and text not yet reached
 * isn't mentioned at all.
 */
final class LiveFeedback
{
    /**
     * @return list<array{status: string, text?: string}>
     */
    public static function judgments(GradedRecitation $result): array
    {
        $diffs = self::withoutUnreachedText($result->diffs);
        $judgments = [];

        foreach ($diffs as $diff) {
            if ($diff->spoken === null) {
                // A forgiven skip isn't an error, so it gets no marker.
                $previous = $judgments[array_key_last($judgments) ?? -1]['status'] ?? null;

                if ($diff->counts && $previous !== 'skipped') {
                    $judgments[] = ['status' => 'skipped'];
                }

                continue;
            }

            if ($diff->spoken !== '') {
                $judgments[] = ['status' => self::status($diff), 'text' => $diff->spoken];
            }
        }

        return $judgments;
    }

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

    private static function status(WordDiff $diff): string
    {
        return match (true) {
            $diff->status === WordStatus::Hinted => 'hinted',
            $diff->status === WordStatus::Inserted && ! $diff->counts => 'ignored',
            $diff->counts => 'wrong',
            default => 'correct',
        };
    }

    /**
     * @param  list<WordDiff>  $diffs
     * @return list<WordDiff>
     */
    private static function withoutUnreachedText(array $diffs): array
    {
        $last = -1;

        foreach ($diffs as $index => $diff) {
            if ($diff->spoken !== null) {
                $last = $index;
            }
        }

        return array_slice($diffs, 0, $last + 1);
    }
}

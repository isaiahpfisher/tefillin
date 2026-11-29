<?php

namespace App\Grading;

use App\Enums\Grade;
use App\Enums\WordStatus;

/**
 * The result of grading one unit, or a whole passage run.
 *
 * errors   = missed + substituted + counted insertions + hinted words
 * accuracy = max(0, (target_words − errors) / target_words)  (§5.6)
 *
 * A number phrase counts as one target word; an expanded contraction as two.
 */
final readonly class GradedRecitation
{
    /**
     * @param  list<WordDiff>  $diffs
     * @param  float  $accuracy  A percentage, 0–100.
     */
    private function __construct(
        public array $diffs,
        public int $targetWords,
        public int $errors,
        public float $accuracy,
        public Grade $grade,
    ) {}

    /**
     * @param  list<WordDiff>  $diffs
     * @param  int  $penalty  Extra errors beyond the diffs (out-of-order units).
     */
    public static function from(array $diffs, int $targetWords, int $threshold, int $penalty = 0): self
    {
        $errors = count(array_filter($diffs, fn (WordDiff $diff) => $diff->counts)) + $penalty;
        $correct = max(0, $targetWords - $errors);

        return new self($diffs, $targetWords, $errors, $correct / $targetWords * 100, Grade::for($correct, $targetWords, $threshold));
    }

    /**
     * The same result with a different grade: a recitation that kept its
     * meaning in Meaning mode (§5.3). Accuracy still shows the wording.
     */
    public function withGrade(Grade $grade): self
    {
        return new self($this->diffs, $this->targetWords, $this->errors, $this->accuracy, $grade);
    }

    /**
     * The same result, starting with something the user said that wasn't
     * graded, so it can still be shown.
     */
    public function startingWith(WordDiff $ignored): self
    {
        return new self([$ignored, ...$this->diffs], $this->targetWords, $this->errors, $this->accuracy, $this->grade);
    }

    /**
     * @return list<WordDiff>
     */
    public function withStatus(WordStatus $status): array
    {
        return array_values(array_filter($this->diffs, fn (WordDiff $diff) => $diff->status === $status));
    }
}

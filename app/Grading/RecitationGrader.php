<?php

namespace App\Grading;

use App\Bible\Book;
use App\Enums\Strictness;
use App\Enums\WordStatus;
use InvalidArgumentException;

/**
 * The grading pipeline: normalize, align, apply strictness rules, score (§5.1).
 *
 * Hints are indexes into the target's tokens, concatenated across units for a
 * passage. Each hinted word counts as missed, even if the user then said it.
 *
 * In a passage, a unit recited out of order keeps its own grade but all of its
 * words count against the passage, the same weight as skipping it: reciting in
 * order is what a passage review tests (§3.1, §5.8).
 */
final class RecitationGrader
{
    /** A unit counts as "recited elsewhere" if this share of it is found. */
    private const MOVED_MATCH_PERCENT = 60;

    public function __construct(
        private Normalizer $normalizer,
        private Aligner $aligner,
        private RecitationRules $rules,
    ) {}

    /**
     * @param  list<int>  $hinted
     */
    public function gradeUnit(string $target, string $transcript, GradingSettings $settings, array $hinted = [], ?Book $book = null): GradedRecitation
    {
        return $this->gradePassage([$target], $transcript, $settings, $hinted, $book)->units[0];
    }

    /**
     * @param  non-empty-list<string>  $unitTexts  In passage order.
     * @param  list<int>  $hinted
     * @param  bool  $inProgress  Whether the user is still reciting, so the rest isn't skipped yet.
     */
    public function gradePassage(array $unitTexts, string $transcript, GradingSettings $settings, array $hinted = [], ?Book $book = null, bool $inProgress = false): GradedPassage
    {
        $strictness = $settings->strictness;
        $target = [];
        $spans = [];

        foreach ($unitTexts as $text) {
            $tokens = $this->normalizer->tokens($text, $strictness);

            if ($tokens === []) {
                throw new InvalidArgumentException('Cannot grade a recitation against empty text.');
            }

            $spans[] = [count($target), count($target) + count($tokens)];
            $target = [...$target, ...$tokens];
        }

        $spoken = $this->normalizer->tokens($transcript, $strictness);
        $alignment = $this->aligner->align($target, $spoken, $strictness, $inProgress);
        [$alignment, $moved] = $this->extractOutOfOrder($alignment, $target, $spoken, $spans, $strictness);

        $byUnit = array_fill(0, count($spans), []);
        $unit = 0;

        foreach ($this->rules->apply($alignment, $target, $spoken, $strictness, $book) as $diff) {
            if ($diff->targetIndex !== null) {
                $unit = $this->unitOf($diff->targetIndex, $spans);
            }

            $byUnit[$unit][] = $diff;
        }

        $penalty = 0;

        foreach ($moved as $index => $words) {
            $byUnit[$index] = $this->rules->apply($words, $target, $spoken, $strictness);
            $penalty += $spans[$index][1] - $spans[$index][0];
        }

        $units = [];
        $skipped = [];
        $all = [];

        foreach ($byUnit as $index => $diffs) {
            if ($this->isSkipped($diffs)) {
                $skipped[] = $index;
                $diffs = array_map($this->countInFull(...), $diffs);
            }

            $diffs = array_map(fn (WordDiff $diff) => $this->applyHint($diff, $hinted), $diffs);
            $units[] = GradedRecitation::from($diffs, $spans[$index][1] - $spans[$index][0], $settings->threshold);
            array_push($all, ...$diffs);
        }

        return new GradedPassage(
            GradedRecitation::from($all, count($target), $settings->threshold, $penalty),
            $units,
            $skipped,
            array_keys($moved),
        );
    }

    /**
     * Grade separately recorded answers. Each is compared only with its own
     * text, so a wrong answer can't be mistaken for part of another.
     *
     * @param  non-empty-list<string>  $unitTexts  In order.
     * @param  non-empty-list<string>  $transcripts  What was said for each.
     * @param  list<int>  $hinted  Indexes across all the texts, as in gradePassage().
     * @param  list<string>  $prompts  What was said of each question before its answer. Shown, not graded.
     */
    public function gradeAnswers(array $unitTexts, array $transcripts, GradingSettings $settings, array $hinted = [], array $prompts = []): GradedPassage
    {
        $units = [];
        $skipped = [];
        $all = [];
        $offset = 0;

        foreach ($unitTexts as $index => $text) {
            $graded = $this->gradePassage([$text], $transcripts[$index], $settings, array_map(fn (int $hint) => $hint - $offset, $hinted));
            $unit = $graded->units[0];
            $diffs = array_map(fn (WordDiff $diff) => $diff->movedBy($offset), $unit->diffs);

            if (($prompts[$index] ?? '') !== '') {
                array_unshift($diffs, WordDiff::prompt($prompts[$index]));
            }

            $units[] = GradedRecitation::from($diffs, $unit->targetWords, $settings->threshold);
            array_push($all, ...$diffs);

            if ($graded->skippedUnits !== []) {
                $skipped[] = $index;
            }

            $offset += $unit->targetWords;
        }

        return new GradedPassage(GradedRecitation::from($all, $offset, $settings->threshold), $units, $skipped, []);
    }

    /**
     * Find units that got little credit in place but were recited elsewhere,
     * and pull them out of the main alignment so they're graded on their own.
     *
     * @param  list<AlignedWord>  $alignment
     * @param  list<Token>  $target
     * @param  list<Token>  $spoken
     * @param  list<array{int, int}>  $spans
     * @return array{list<AlignedWord>, array<int, list<AlignedWord>>}
     */
    private function extractOutOfOrder(array $alignment, array $target, array $spoken, array $spans, Strictness $strictness): array
    {
        $moved = [];

        if (count($spans) < 2) {
            return [$alignment, $moved];
        }

        foreach ($spans as $unit => [$start, $end]) {
            $size = $end - $start;
            $inPlace = count(array_filter($alignment, fn (AlignedWord $w) => $w->target !== null && $w->target >= $start && $w->target < $end
                && $w->spoken !== null && $target[$w->target]->key === $spoken[$w->spoken]->key));

            if ($inPlace * 2 >= $size) {
                continue;
            }

            $unitTokens = array_slice($target, $start, $size);

            foreach ($this->insertionRuns($alignment) as $run) {
                $runTokens = array_map(fn (int $i) => $spoken[$i], $run);
                $local = $this->aligner->align($unitTokens, $runTokens, $strictness);
                $matches = array_keys(array_filter($local, fn (AlignedWord $w) => $w->target !== null && $w->spoken !== null
                    && $unitTokens[$w->target]->key === $runTokens[$w->spoken]->key));

                if (count($matches) * 100 < $size * self::MOVED_MATCH_PERCENT) {
                    continue;
                }

                $words = [];

                foreach ($local as $k => $word) {
                    // Words around the recited unit stay with the main alignment.
                    if ($word->target !== null || ($k > $matches[0] && $k < $matches[count($matches) - 1])) {
                        $words[] = new AlignedWord(
                            $word->target === null ? null : $word->target + $start,
                            $word->spoken === null ? null : $run[$word->spoken],
                        );
                    }
                }

                $moved[$unit] = $words;
                $consumed = array_filter(array_column($words, 'spoken'), fn ($spokenIndex) => $spokenIndex !== null);
                $remaining = [];

                foreach ($alignment as $word) {
                    if ($word->target !== null && $word->target >= $start && $word->target < $end) {
                        if ($word->spoken !== null) {
                            $remaining[] = new AlignedWord(null, $word->spoken);
                        }
                    } elseif ($word->target !== null || ! in_array($word->spoken, $consumed, true)) {
                        $remaining[] = $word;
                    }
                }

                $alignment = $remaining;

                break;
            }
        }

        return [$alignment, $moved];
    }

    /**
     * @param  list<AlignedWord>  $alignment
     * @return list<list<int>> Spoken indexes of each consecutive run of insertions.
     */
    private function insertionRuns(array $alignment): array
    {
        $runs = [];
        $run = [];

        foreach ($alignment as $word) {
            if ($word->target === null && $word->spoken !== null) {
                $run[] = $word->spoken;
            } elseif ($run !== []) {
                $runs[] = $run;
                $run = [];
            }
        }

        if ($run !== []) {
            $runs[] = $run;
        }

        return $runs;
    }

    /**
     * @param  list<array{int, int}>  $spans
     */
    private function unitOf(int $targetIndex, array $spans): int
    {
        foreach ($spans as $unit => [$start, $end]) {
            if ($targetIndex >= $start && $targetIndex < $end) {
                return $unit;
            }
        }

        throw new InvalidArgumentException("Target index {$targetIndex} is outside the passage.");
    }

    /**
     * @param  list<WordDiff>  $diffs
     */
    private function isSkipped(array $diffs): bool
    {
        foreach ($diffs as $diff) {
            if ($diff->targetIndex !== null && $diff->status !== WordStatus::Missing) {
                return false;
            }
        }

        return true;
    }

    /**
     * All of a skipped unit's words count as missed, function words included (§5.8).
     */
    private function countInFull(WordDiff $diff): WordDiff
    {
        return $diff->status === WordStatus::Missing
            ? new WordDiff(WordStatus::Missing, $diff->targetIndex, $diff->target, null, true)
            : $diff;
    }

    /**
     * @param  list<int>  $hinted
     */
    private function applyHint(WordDiff $diff, array $hinted): WordDiff
    {
        return $diff->targetIndex !== null && in_array($diff->targetIndex, $hinted, true)
            ? new WordDiff(WordStatus::Hinted, $diff->targetIndex, $diff->target, $diff->spoken, true)
            : $diff;
    }
}

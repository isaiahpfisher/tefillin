<?php

namespace App\Grading\Meaning;

use App\Bible\Book;
use App\Enums\Forgiveness;
use App\Enums\Grade;
use App\Enums\Strictness;
use App\Enums\WordStatus;
use App\Grading\ClauseSplitter;
use App\Grading\GradedPassage;
use App\Grading\GradedRecitation;
use App\Grading\Normalizer;
use App\Grading\Token;
use App\Grading\WordDiff;
use Illuminate\Support\Facades\Log;

/**
 * Meaning mode (§5.3). Runs after the run has been graded as Standard. It
 * decides two things: whether a unit that failed on its words passes anyway,
 * and how much of its meaning was kept, which sets its grade and so when it's
 * next due.
 *
 * A unit that failed passes if each of its clauses either is close to word
 * perfect, or keeps its meaning. Keeping its meaning means passing the guard
 * checks (no hinted words, the same negation, every name or another that
 * clearly means the same; and enough of the
 * unit's words said, so a vaguely related sentence can't pass) and then
 * scoring at least the translation's threshold from the meaning service, after
 * archaic English is modernized on both sides.
 *
 * That score only says the two agree, and a shorter version of a text agrees
 * with it. How much was kept comes from the service's coverage instead:
 * whether what was said implies all of the target. Clauses are averaged by
 * length, and none counts for less than its share of words said right. Every
 * clause with a mistake is measured, even in a unit that passed on its words,
 * so a closer recitation is never due sooner than a looser one.
 *
 * Meaning never lowers a grade, except for a dropped or added negation, which
 * no word accuracy excuses: "should perish" for "should not perish" is graded
 * Again. If the service can't be reached, the word grades stand.
 */
class SemanticVerseChecker
{
    /** Inserted words that aren't part of what the user meant to say. */
    private const DISCARDED = [Forgiveness::Restart, Forgiveness::SelfCorrection, Forgiveness::Reference, Forgiveness::Prompt];

    /** How many diffs either side a moved word's missing twin may be. */
    private const MOVED_REACH = 3;

    public function __construct(
        private SimilarityScorer $scorer,
        private Normalizer $normalizer = new Normalizer,
        private ClauseSplitter $splitter = new ClauseSplitter,
        private ArchaicNormalizer $archaic = new ArchaicNormalizer,
        private MeaningGuards $guards = new MeaningGuards,
    ) {}

    /**
     * @param  GradedPassage  $graded  Graded in Meaning (or Standard) mode.
     * @param  non-empty-list<string>  $unitTexts  The texts it was graded against, in order.
     * @param  list<int>  $hinted  Target token indexes, across the whole run.
     * @param  string|null  $translation  The translation code, for its threshold.
     * @param  Book|null  $book  The book the run is from, which decides who "Lord" can mean.
     */
    public function check(GradedPassage $graded, array $unitTexts, array $hinted = [], ?string $translation = null, ?Book $book = null): MeaningCheck
    {
        $threshold = self::thresholdFor($translation);
        $offset = 0;
        $pending = [];

        /** @var array<int, MeaningOutcome> $unchecked Units decided without their clauses. */
        $unchecked = [];

        /** @var array<int, list<ClauseResult>> $clauses */
        $clauses = [];

        /** @var array<int, true> $overturned Units that passed on their words but changed a negation. */
        $overturned = [];

        foreach ($unitTexts as $index => $text) {
            $tokens = $this->normalizer->tokens($text, Strictness::Meaning);
            $unit = $graded->units[$index];
            $names = new SameNames($tokens, $book);
            $start = $offset;
            $offset += count($tokens);

            if (in_array($index, $graded->skippedUnits, true) || in_array($index, $graded->outOfOrderUnits, true)) {
                $unchecked[$index] = MeaningOutcome::NotChecked;
            } elseif ($unit->errors === 0) {
                $unchecked[$index] = MeaningOutcome::NotNeeded;
            } else {
                // However close the words, a mistake can flip the meaning.
                $negations = $unit->grade !== Grade::Again ? $this->negations($tokens, $start, $unit, $names) : [];

                if ($negations === []) {
                    $clauses[$index] = $this->clauses($tokens, $start, $unit, $names, $hinted, $pending, $index);
                } else {
                    $clauses[$index] = $negations;
                    $overturned[$index] = true;
                }
            }
        }

        [$scored, $model] = $this->scoreClauses($pending, $threshold);

        $units = [];
        $results = [];

        /** @var array<int, list<ClauseResult>|null> $measured Each unit's clauses, or null if they weren't all measured. */
        $measured = [];

        foreach ($graded->units as $index => $unit) {
            if (isset($unchecked[$index])) {
                $result = new MeaningResult($unchecked[$index], $threshold);
                $measured[$index] = $unchecked[$index] === MeaningOutcome::NotNeeded
                    ? [new ClauseResult(0, $unit->targetWords, ClauseStatus::Fine)]
                    : null;
            } elseif (isset($overturned[$index])) {
                $result = new MeaningResult(MeaningOutcome::Overturned, $threshold, $clauses[$index]);
                $unit = $unit->withGrade(Grade::Again);
                $measured[$index] = null;
            } else {
                $unitClauses = array_map(
                    fn (ClauseResult $clause, int $n) => isset($scored[$index][$n])
                        ? $clause->withScore($scored[$index][$n]['score'], $scored[$index][$n]['covered'], $threshold)
                        : $clause,
                    $clauses[$index],
                    array_keys($clauses[$index]),
                );
                $measured[$index] = $unitClauses;
                [$unit, $result] = $unit->grade === Grade::Again
                    ? $this->gradeFailed($unit, $unitClauses, $threshold, $model)
                    : $this->gradePassed($unit, $unitClauses, $threshold, $model);
            }

            $units[] = $unit;
            $results[] = $result;
        }

        [$passage, $passageResult] = $this->passage($graded, $units, $results, $measured, $threshold, $model);

        return new MeaningCheck(
            new GradedPassage($passage, $units, $graded->skippedUnits, $graded->outOfOrderUnits),
            $results,
            $passageResult,
        );
    }

    /**
     * A unit that failed on its words: passes on its meaning, graded by how
     * much was kept, or keeps its word grade.
     *
     * @param  list<ClauseResult>  $clauses
     * @return array{GradedRecitation, MeaningResult}
     */
    private function gradeFailed(GradedRecitation $unit, array $clauses, float $threshold, ?string $model): array
    {
        $outcome = $this->outcome($clauses);
        $kept = $outcome === MeaningOutcome::Passed ? $this->kept($clauses) : null;

        if ($kept !== null && $kept * 100 < config()->integer('tefillin.meaning.min_kept')) {
            $outcome = MeaningOutcome::Incomplete;
        }

        return [
            $outcome === MeaningOutcome::Passed ? $unit->withGrade($this->gradeFor($clauses)) : $unit,
            new MeaningResult($outcome, $threshold, $clauses, $model, $kept),
        ];
    }

    /**
     * A unit that passed on its words: its mistakes may only have been
     * rewording, which can raise its grade.
     *
     * @param  list<ClauseResult>  $clauses
     * @return array{GradedRecitation, MeaningResult}
     */
    private function gradePassed(GradedRecitation $unit, array $clauses, float $threshold, ?string $model): array
    {
        $grade = $this->kept($clauses) === null ? $unit->grade : $this->gradeFor($clauses);

        return $grade->isBetterThan($unit->grade)
            ? [$unit->withGrade($grade), new MeaningResult(MeaningOutcome::Raised, $threshold, $clauses, $model, $this->kept($clauses))]
            : [$unit, new MeaningResult(MeaningOutcome::NotNeeded, $threshold)];
    }

    /**
     * The grade for how much meaning was kept. Good if it wasn't measured.
     *
     * @param  list<ClauseResult>  $clauses
     */
    private function gradeFor(array $clauses): Grade
    {
        $kept = $this->kept($clauses);
        $complete = array_filter($clauses, fn (ClauseResult $clause) => ! $clause->complete) === [];

        return match (true) {
            $kept === null => Grade::Good,
            $complete && $kept * 100 >= config()->integer('tefillin.meaning.easy_from') => Grade::Easy,
            $kept * 100 >= Grade::GOOD_FROM => Grade::Good,
            default => Grade::Hard,
        };
    }

    /**
     * The share of the meaning that was said, 0–1, weighing each clause by its
     * length. Null if any of them couldn't be measured.
     *
     * @param  list<ClauseResult>  $clauses
     */
    private function kept(array $clauses): ?float
    {
        $kept = 0.0;
        $words = 0;

        foreach ($clauses as $clause) {
            if ($clause->kept === null) {
                return null;
            }

            $kept += $clause->kept * ($clause->end - $clause->start);
            $words += $clause->end - $clause->start;
        }

        return $words === 0 ? null : $kept / $words;
    }

    /**
     * Rewording can carry words across a clause boundary ("be not afraid,
     * neither…" → "do not | be afraid or…"), so a clause that scored low gets
     * a second chance with the clauses either side of it, if anything was said
     * for it. A changed meaning still fails, and something left out is still
     * missing: the model sees both in the wider text too.
     *
     * @param  list<array{unit: int, clause: int, reference: string, attempt: string, context: array{reference: string, attempt: string}|null}>  $pending
     * @return array{array<int, array<int, array{score: float, covered: float|null}>>, string|null} Unit => clause => scores, and the model.
     */
    private function scoreClauses(array $pending, float $threshold): array
    {
        $first = $this->score($pending);

        if ($first === null) {
            return [[], null];
        }

        $scored = [];
        $retry = [];

        foreach ($pending as $n => ['unit' => $unit, 'clause' => $clause, 'context' => $context]) {
            $scores = ['score' => $first->scores[$n], 'covered' => $first->covered[$n] ?? null];
            $scored[$unit][$clause] = $scores;

            if ($context !== null && min($scores['score'], $scores['covered'] ?? 1) < $threshold) {
                $retry[] = ['unit' => $unit, 'clause' => $clause, ...$context];
            }
        }

        $second = $this->score($retry);

        foreach ($second === null ? [] : $retry as $n => ['unit' => $unit, 'clause' => $clause]) {
            ['score' => $score, 'covered' => $covered] = $scored[$unit][$clause];
            $scored[$unit][$clause] = [
                'score' => max($score, $second->scores[$n]),
                'covered' => $covered === null ? null : max($covered, $second->covered[$n] ?? 0),
            ];
        }

        return [$scored, $first->model];
    }

    public static function thresholdFor(?string $translation): float
    {
        $thresholds = (array) config('tefillin.meaning.thresholds', []);
        $value = $translation !== null ? ($thresholds[strtoupper($translation)] ?? null) : null;

        return (float) ($value ?? config('tefillin.meaning.threshold', 0.85));
    }

    /**
     * Judge each clause by its words, and queue those with mistakes to be
     * scored. In a unit that passed on its words, a clause can't fail.
     *
     * @param  list<Token>  $tokens  The unit's tokens.
     * @param  int  $start  Index of the unit's first token in the run.
     * @param  list<int>  $hinted
     * @param  list<array{unit: int, clause: int, reference: string, attempt: string, context: array{reference: string, attempt: string}|null}>  $pending
     * @return list<ClauseResult>
     */
    private function clauses(array $tokens, int $start, GradedRecitation $unit, SameNames $names, array $hinted, array &$pending, int $unitIndex): array
    {
        ['spans' => $spans, 'spoken' => $spokenByClause, 'targets' => $targets, 'spokens' => $spokens] = $this->clauseWords($tokens, $start, $unit, $names);
        $okAccuracy = (int) config('tefillin.meaning.clause_ok_accuracy', 90);
        $passedOnWords = $unit->grade !== Grade::Again;

        // Over the whole unit: one short clause may fairly share no words
        // with its target ("everlasting life", "live forever").
        $saidInUnit = $this->normalizer->tokens(implode(' ', array_merge(...array_column($spokenByClause, 'said'))), Strictness::Meaning);
        $lowOverlap = $this->guards->overlap(
            $names->unify($this->archaic->modernize(array_map(SameNames::word(...), $tokens))),
            $names->unify($this->archaic->modernize(array_map(SameNames::word(...), $saidInUnit))),
        ) < (int) config('tefillin.meaning.min_word_overlap', 50);

        $results = [];

        foreach ($spans as $n => [$from, $to]) {
            $globalFrom = $start + $from;
            $globalTo = $start + $to;
            $clauseTokens = array_slice($tokens, $from, $to - $from);
            $words = $to - $from;
            $errors = $spokenByClause[$n]['errors'];
            $kept = max(0, $words - $errors) / $words;

            $negation = $this->negation($targets, $spokens, $n);

            // Names may move between clauses when reworded; any part of the unit will do.
            $name = $this->guards->missingName(
                $clauseTokens,
                $this->afterBreak($tokens, $from, $to),
                $saidInUnit,
                array_map($names->acceptedFor(...), range($from, $to - 1)),
            );
            $isHinted = $this->isHinted($globalFrom, $globalTo, $hinted);

            [$status, $detail] = match (true) {
                $errors === 0, $passedOnWords => [ClauseStatus::Fine, null],
                // Before the word accuracy: in a long clause, one missing
                // "not" leaves it over 90%.
                $negation !== null && ! $isHinted && ! $lowOverlap => [ClauseStatus::Negation, $negation],
                $kept * 100 >= $okAccuracy => [ClauseStatus::Fine, null],
                $isHinted => [ClauseStatus::Hinted, null],
                $lowOverlap => [ClauseStatus::LowOverlap, null],
                $name !== null => [ClauseStatus::MissingName, $name],
                default => [ClauseStatus::Unscored, null],
            };

            $result = new ClauseResult($globalFrom, $globalTo, $status, detail: $detail, kept: $kept, complete: $errors === 0);

            // A hinted word or a missing name can't be put down to rewording.
            $canBeReworded = $errors > 0 && ! $isHinted && ! $lowOverlap && $name === null;

            if ($status === ClauseStatus::Unscored || ($status === ClauseStatus::Fine && $canBeReworded)) {
                $pending[] = [
                    'unit' => $unitIndex,
                    'clause' => $n,
                    'reference' => implode(' ', $targets[$n]),
                    'attempt' => implode(' ', $spokens[$n]),
                    // Nothing said for a clause means it was left out, not moved,
                    // and a whole verse always implies a shorter version of itself.
                    'context' => count($spans) > 1 && $spokens[$n] !== []
                        ? ['reference' => implode(' ', $this->window($targets, $n)), 'attempt' => implode(' ', $this->window($spokens, $n))]
                        : null,
                ];
            }

            $results[] = $result;
        }

        return $results;
    }

    /**
     * For a unit that passed on its words with mistakes: each clause, as Fine
     * or as a Negation if a mistake dropped or added one ("should perish" for
     * "should not perish"). Empty if none did.
     *
     * @param  list<Token>  $tokens  The unit's tokens.
     * @return list<ClauseResult>
     */
    private function negations(array $tokens, int $start, GradedRecitation $unit, SameNames $names): array
    {
        ['spans' => $spans, 'targets' => $targets, 'spokens' => $spokens] = $this->clauseWords($tokens, $start, $unit, $names);
        $results = [];
        $changed = false;

        foreach ($spans as $n => [$from, $to]) {
            $negation = $this->negation($targets, $spokens, $n);
            $changed = $changed || $negation !== null;
            $results[] = new ClauseResult($start + $from, $start + $to, $negation === null ? ClauseStatus::Fine : ClauseStatus::Negation, detail: $negation);
        }

        return $changed ? $results : [];
    }

    /**
     * The unit's clauses, what was said for each, and the modernized words of
     * each as written and as said.
     *
     * @param  list<Token>  $tokens  The unit's tokens.
     * @return array{spans: list<array{int, int}>, spoken: list<array{said: list<string>, errors: int}>, targets: list<list<string>>, spokens: list<list<string>>}
     */
    private function clauseWords(array $tokens, int $start, GradedRecitation $unit, SameNames $names): array
    {
        $spans = $this->splitter->spans($tokens);
        $spoken = $this->spokenByClause($unit->diffs, $spans, $start);

        return [
            'spans' => $spans,
            'spoken' => $spoken,
            'targets' => array_map(fn (array $span) => $names->rewrite($this->archaic->modernize(array_column(array_slice($tokens, $span[0], $span[1] - $span[0]), 'word'))), $spans),
            'spokens' => array_map(fn (array $clause) => $names->rewrite($this->archaic->modernize(array_column($this->normalizer->tokens(implode(' ', $clause['said']), Strictness::Meaning), 'word'))), $spoken),
        ];
    }

    /**
     * The negation clause $n dropped or added, if any.
     *
     * @param  list<list<string>>  $targets
     * @param  list<list<string>>  $spokens
     */
    private function negation(array $targets, array $spokens, int $n): ?string
    {
        // A reworded clause can borrow words from its neighbours ("be not
        // afraid, neither be dismayed" → "do not be afraid or dismayed"),
        // so a negation counts if it's said, or written, next door.
        return $this->guards->negation($targets[$n], $this->window($spokens, $n), $spokens[$n], $this->window($targets, $n));
    }

    /**
     * What was said for each clause, in order, and the errors counted against
     * it. An inserted word belongs to the clause of the target word before it.
     *
     * @param  list<WordDiff>  $diffs
     * @param  list<array{int, int}>  $spans  Unit-local token indexes.
     * @return list<array{said: list<string>, errors: int}>
     */
    private function spokenByClause(array $diffs, array $spans, int $start): array
    {
        $said = array_fill(0, count($spans), []);
        $errors = array_fill(0, count($spans), 0);
        $current = 0;

        foreach ($diffs as $i => $diff) {
            if ($diff->targetIndex !== null) {
                $current = $this->clauseOf($diff->targetIndex - $start, $spans) ?? $current;
            }

            if ($diff->counts) {
                $errors[$current]++;
            }

            if ($diff->spoken !== null && $diff->spoken !== '' && ! $this->isDiscarded($diffs, $i)) {
                $said[$current][] = $diff->spoken;
            }
        }

        return array_map(fn (array $words, int $count) => ['said' => $words, 'errors' => $count], $said, $errors);
    }

    /**
     * Whether an inserted word isn't part of what the user meant to say. A
     * "self-correction" that's missing from the target nearby was moved, not
     * corrected: "have I not commanded" for "have not I commanded".
     *
     * @param  list<WordDiff>  $diffs
     */
    private function isDiscarded(array $diffs, int $i): bool
    {
        $diff = $diffs[$i];

        if (! in_array($diff->forgiveness, self::DISCARDED, true)) {
            return false;
        }

        if ($diff->forgiveness !== Forgiveness::SelfCorrection || ($key = $this->key((string) $diff->spoken)) === null) {
            return true;
        }

        foreach (array_slice($diffs, max(0, $i - self::MOVED_REACH), 2 * self::MOVED_REACH + 1) as $other) {
            if ($other->status === WordStatus::Missing && $other->target !== null && $this->key($other->target) === $key) {
                return false;
            }
        }

        return true;
    }

    private function key(string $display): ?string
    {
        return $this->normalizer->tokens($display, Strictness::Meaning)[0]->key ?? null;
    }

    /**
     * The words of clause $n and the clauses either side of it.
     *
     * @param  list<list<string>>  $clauses
     * @return list<string>
     */
    private function window(array $clauses, int $n): array
    {
        return array_merge(...array_slice($clauses, max(0, $n - 1), $n === 0 ? 2 : 3));
    }

    /**
     * @param  list<array{int, int}>  $spans
     */
    private function clauseOf(int $index, array $spans): ?int
    {
        foreach ($spans as $n => [$from, $to]) {
            if ($index >= $from && $index < $to) {
                return $n;
            }
        }

        return null;
    }

    /**
     * For each token in [$from, $to): whether it starts the unit or follows punctuation.
     *
     * @param  list<Token>  $tokens
     * @return list<bool>
     */
    private function afterBreak(array $tokens, int $from, int $to): array
    {
        $flags = [];
        $previous = null;

        for ($i = $from - 1; $i >= 0 && $previous === null; $i--) {
            $previous = $tokens[$i]->display !== '' ? $tokens[$i]->display : null;
        }

        for ($i = $from; $i < $to; $i++) {
            $flags[] = $previous === null || preg_match('/[,;:.?!\x{2014}(\'"\x{201C}\x{2018}\]\)]$/u', $previous) === 1;

            if ($tokens[$i]->display !== '') {
                $previous = $tokens[$i]->display;
            }
        }

        // An opening quote on the word itself also starts a quotation.
        foreach ($flags as $n => $flag) {
            $flags[$n] = $flag || preg_match('/^[\'"\x{201C}\x{2018}(]/u', $tokens[$from + $n]->display) === 1;
        }

        return $flags;
    }

    /**
     * @param  list<int>  $hinted
     */
    private function isHinted(int $from, int $to, array $hinted): bool
    {
        foreach ($hinted as $index) {
            if ($index >= $from && $index < $to) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array{reference: string, attempt: string, ...}>  $pairs
     * @return Similarities|null Null if the service failed.
     */
    private function score(array $pairs): ?Similarities
    {
        if ($pairs === []) {
            return new Similarities([], '', []);
        }

        try {
            return $this->scorer->scores(array_map(
                fn (array $pair) => ['reference' => $pair['reference'], 'attempt' => $pair['attempt']],
                $pairs,
            ));
        } catch (SimilarityFailed $e) {
            Log::warning('Meaning check unavailable; using the word grade.', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * @param  list<ClauseResult>  $clauses
     */
    private function outcome(array $clauses): MeaningOutcome
    {
        $statuses = array_map(fn (ClauseResult $clause) => $clause->status, $clauses);

        return match (true) {
            array_filter($statuses, fn (ClauseStatus $status) => $status->isRejection()) !== [] => MeaningOutcome::Rejected,
            in_array(ClauseStatus::Unscored, $statuses, true) => MeaningOutcome::Unavailable,
            default => MeaningOutcome::Passed,
        };
    }

    /**
     * A passage that failed on its words passes once every unit passes, recited
     * in order. Either way, its grade comes from how much meaning was kept
     * across all of it, if that's better than its word grade.
     *
     * @param  list<GradedRecitation>  $units  After Meaning mode.
     * @param  list<MeaningResult>  $results
     * @param  array<int, list<ClauseResult>|null>  $measured  Each unit's clauses, if they were all measured.
     * @return array{GradedRecitation, MeaningResult}
     */
    private function passage(GradedPassage $graded, array $units, array $results, array $measured, float $threshold, ?string $model): array
    {
        $passage = $graded->passage;
        $outcomes = array_map(fn (MeaningResult $result) => $result->outcome, $results);
        $inOrder = $graded->skippedUnits === [] && $graded->outOfOrderUnits === [];
        $allPassed = array_filter($units, fn (GradedRecitation $unit) => $unit->grade === Grade::Again) === [];
        $clauses = in_array(null, $measured, true) ? [] : array_merge(...array_values($measured));
        $kept = $this->kept($clauses);

        if ($passage->grade !== Grade::Again) {
            // Passed on its words, but a unit dropped or added a negation.
            if (array_filter($results, fn (MeaningResult $result) => $result->changedNegation()) !== []) {
                return [$passage->withGrade(Grade::Again), new MeaningResult(MeaningOutcome::Overturned, $threshold)];
            }

            $grade = $inOrder && $allPassed && $kept !== null ? $this->gradeFor($clauses) : $passage->grade;

            return $grade->isBetterThan($passage->grade)
                ? [$passage->withGrade($grade), new MeaningResult(MeaningOutcome::Raised, $threshold, model: $model, kept: $kept)]
                : [$passage, new MeaningResult(MeaningOutcome::NotNeeded, $threshold)];
        }

        if (! $inOrder) {
            return [$passage, new MeaningResult(MeaningOutcome::NotChecked, $threshold)];
        }

        if ($allPassed) {
            return [$passage->withGrade($this->gradeFor($clauses)), new MeaningResult(MeaningOutcome::Passed, $threshold, model: $model, kept: $kept)];
        }

        return [$passage, new MeaningResult(match (true) {
            in_array(MeaningOutcome::Rejected, $outcomes, true), in_array(MeaningOutcome::Overturned, $outcomes, true) => MeaningOutcome::Rejected,
            in_array(MeaningOutcome::Incomplete, $outcomes, true) => MeaningOutcome::Incomplete,
            in_array(MeaningOutcome::Unavailable, $outcomes, true) => MeaningOutcome::Unavailable,
            default => MeaningOutcome::Rejected,
        }, $threshold, model: $model)];
    }
}

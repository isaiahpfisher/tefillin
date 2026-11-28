<?php

namespace App\Grading\Meaning;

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
 * Meaning mode (§5.3). Runs after the run has been graded as Standard: a unit
 * that failed can still pass if each of its clauses either is close to word
 * perfect, or keeps its meaning.
 *
 * Keeping its meaning means passing the guard checks (no hinted words, the
 * same negation, every name; and enough of the unit's words said, so a vaguely
 * related sentence can't pass) and then scoring at least the translation's
 * threshold from the meaning service, after archaic English is modernized on
 * both sides. All clauses of a run go to the service in one request.
 *
 * A unit that passes is graded Good, whatever its word accuracy. If the
 * service can't be reached, the word grades stand.
 *
 * A unit that passed on its words with mistakes is still checked for a
 * dropped or added negation, which no word accuracy excuses: "should perish"
 * for "should not perish" is graded Again.
 */
class SemanticVerseChecker
{
    /** Inserted words that aren't part of what the user meant to say. */
    private const DISCARDED = [Forgiveness::Restart, Forgiveness::SelfCorrection, Forgiveness::Reference];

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
     */
    public function check(GradedPassage $graded, array $unitTexts, array $hinted = [], ?string $translation = null): MeaningCheck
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
            $start = $offset;
            $offset += count($tokens);

            if (in_array($index, $graded->skippedUnits, true) || in_array($index, $graded->outOfOrderUnits, true)) {
                $unchecked[$index] = MeaningOutcome::NotChecked;
            } elseif ($unit->grade !== Grade::Again) {
                // Close enough word for word, unless a mistake flipped the meaning.
                $negations = $unit->errors > 0 ? $this->negations($tokens, $start, $unit) : [];

                if ($negations === []) {
                    $unchecked[$index] = MeaningOutcome::NotNeeded;
                } else {
                    $clauses[$index] = $negations;
                    $overturned[$index] = true;
                }
            } else {
                $clauses[$index] = $this->clauses($tokens, $start, $unit, $hinted, $pending, $index);
            }
        }

        [$scores, $model, $failed] = $this->score($pending);

        /** @var array<int, array<int, float>> $scored Unit => clause => score. */
        $scored = [];

        foreach ($pending as $n => ['unit' => $unit, 'clause' => $clause]) {
            if (! $failed) {
                $scored[$unit][$clause] = $scores[$n];
            }
        }

        // Rewording can carry words across a clause boundary ("be not afraid,
        // neither…" → "do not | be afraid or…"), so a clause that scored low
        // gets a second chance with the clauses either side of it, if anything
        // was said for it. A changed meaning still fails: the model sees a
        // contradiction in the wider text too.
        $retry = array_values(array_filter(
            $pending,
            fn (array $pair) => ! $failed && $pair['context'] !== null && $scored[$pair['unit']][$pair['clause']] < $threshold,
        ));

        if ($retry !== []) {
            [$contextScores, , $contextFailed] = $this->score(array_map(fn (array $pair) => ['reference' => $pair['context']['reference'], 'attempt' => $pair['context']['attempt']], $retry));

            foreach ($contextFailed ? [] : $retry as $n => ['unit' => $unit, 'clause' => $clause]) {
                $scored[$unit][$clause] = max($scored[$unit][$clause], $contextScores[$n]);
            }
        }

        $units = [];
        $results = [];

        foreach ($graded->units as $index => $unit) {
            if (isset($unchecked[$index])) {
                $result = new MeaningResult($unchecked[$index], $threshold);
            } elseif (isset($overturned[$index])) {
                $result = new MeaningResult(MeaningOutcome::Overturned, $threshold, $clauses[$index]);
            } else {
                $unitClauses = array_map(
                    fn (ClauseResult $clause, int $n) => isset($scored[$index][$n]) ? $clause->withScore($scored[$index][$n], $threshold) : $clause,
                    $clauses[$index] ?? [],
                    array_keys($clauses[$index] ?? []),
                );
                $result = new MeaningResult($this->outcome($unitClauses), $threshold, $unitClauses, $model);
            }

            $units[] = match ($result->outcome) {
                MeaningOutcome::Passed => $unit->withGrade(Grade::Good),
                MeaningOutcome::Overturned => $unit->withGrade(Grade::Again),
                default => $unit,
            };
            $results[] = $result;
        }

        [$passage, $passageResult] = $this->passage($graded, $units, $results, $threshold, $model);

        return new MeaningCheck(
            new GradedPassage($passage, $units, $graded->skippedUnits, $graded->outOfOrderUnits),
            $results,
            $passageResult,
        );
    }

    public static function thresholdFor(?string $translation): float
    {
        $thresholds = (array) config('tefillin.meaning.thresholds', []);
        $value = $translation !== null ? ($thresholds[strtoupper($translation)] ?? null) : null;

        return (float) ($value ?? config('tefillin.meaning.threshold', 0.85));
    }

    /**
     * Judge each clause of a failed unit by its words, and queue the ones that
     * need scoring.
     *
     * @param  list<Token>  $tokens  The unit's tokens.
     * @param  int  $start  Index of the unit's first token in the run.
     * @param  list<int>  $hinted
     * @param  list<array{unit: int, clause: int, reference: string, attempt: string, context: array{reference: string, attempt: string}|null}>  $pending
     * @return list<ClauseResult>
     */
    private function clauses(array $tokens, int $start, GradedRecitation $unit, array $hinted, array &$pending, int $unitIndex): array
    {
        ['spans' => $spans, 'spoken' => $spokenByClause, 'targets' => $targets, 'spokens' => $spokens] = $this->clauseWords($tokens, $start, $unit);
        $okAccuracy = (int) config('tefillin.meaning.clause_ok_accuracy', 90);

        // Over the whole unit: one short clause may fairly share no words
        // with its target ("everlasting life", "live forever").
        $saidInUnit = $this->normalizer->tokens(implode(' ', array_merge(...array_column($spokenByClause, 'said'))), Strictness::Meaning);
        $lowOverlap = $this->guards->overlap(
            $this->archaic->modernize(array_column($tokens, 'word')),
            $this->archaic->modernize(array_column($saidInUnit, 'word')),
        ) < (int) config('tefillin.meaning.min_word_overlap', 50);

        $results = [];

        foreach ($spans as $n => [$from, $to]) {
            $globalFrom = $start + $from;
            $globalTo = $start + $to;
            $clauseTokens = array_slice($tokens, $from, $to - $from);
            $words = $to - $from;
            $accuracy = max(0, $words - $spokenByClause[$n]['errors']) / $words * 100;

            $negation = $this->negation($targets, $spokens, $n);

            // Names may move between clauses when reworded; any part of the unit will do.
            $name = $this->guards->missingName($clauseTokens, $this->afterBreak($tokens, $from, $to), $saidInUnit);

            $result = match (true) {
                $accuracy >= $okAccuracy => new ClauseResult($globalFrom, $globalTo, ClauseStatus::Fine),
                $this->isHinted($globalFrom, $globalTo, $hinted) => new ClauseResult($globalFrom, $globalTo, ClauseStatus::Hinted),
                $lowOverlap => new ClauseResult($globalFrom, $globalTo, ClauseStatus::LowOverlap),
                $negation !== null => new ClauseResult($globalFrom, $globalTo, ClauseStatus::Negation, detail: $negation),
                $name !== null => new ClauseResult($globalFrom, $globalTo, ClauseStatus::MissingName, detail: $name),
                default => new ClauseResult($globalFrom, $globalTo, ClauseStatus::Unscored),
            };

            if ($result->status === ClauseStatus::Unscored) {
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
    private function negations(array $tokens, int $start, GradedRecitation $unit): array
    {
        ['spans' => $spans, 'targets' => $targets, 'spokens' => $spokens] = $this->clauseWords($tokens, $start, $unit);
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
    private function clauseWords(array $tokens, int $start, GradedRecitation $unit): array
    {
        $spans = $this->splitter->spans($tokens);
        $spoken = $this->spokenByClause($unit->diffs, $spans, $start);

        return [
            'spans' => $spans,
            'spoken' => $spoken,
            'targets' => array_map(fn (array $span) => $this->archaic->modernize(array_column(array_slice($tokens, $span[0], $span[1] - $span[0]), 'word')), $spans),
            'spokens' => array_map(fn (array $clause) => $this->archaic->modernize(array_column($this->normalizer->tokens(implode(' ', $clause['said']), Strictness::Meaning), 'word')), $spoken),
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
     * @param  list<array{reference: string, attempt: string}>  $pending
     * @return array{list<float>, string|null, bool} Scores, model, and whether the service failed.
     */
    private function score(array $pending): array
    {
        if ($pending === []) {
            return [[], null, false];
        }

        try {
            $similarities = $this->scorer->scores(array_map(
                fn (array $pair) => ['reference' => $pair['reference'], 'attempt' => $pair['attempt']],
                $pending,
            ));

            return [$similarities->scores, $similarities->model, false];
        } catch (SimilarityFailed $e) {
            Log::warning('Meaning check unavailable; using the word grade.', ['error' => $e->getMessage()]);

            return [[], null, true];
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
     * A passage that failed passes once every unit passes, recited in order.
     *
     * @param  list<GradedRecitation>  $units  After Meaning mode.
     * @param  list<MeaningResult>  $results
     * @return array{GradedRecitation, MeaningResult}
     */
    private function passage(GradedPassage $graded, array $units, array $results, float $threshold, ?string $model): array
    {
        $passage = $graded->passage;
        $outcomes = array_map(fn (MeaningResult $result) => $result->outcome, $results);

        // Passed on its words, but a unit dropped or added a negation.
        if ($passage->grade !== Grade::Again) {
            return array_filter($results, fn (MeaningResult $result) => $result->changedNegation()) !== []
                ? [$passage->withGrade(Grade::Again), new MeaningResult(MeaningOutcome::Overturned, $threshold)]
                : [$passage, new MeaningResult(MeaningOutcome::NotNeeded, $threshold)];
        }

        if ($graded->skippedUnits !== [] || $graded->outOfOrderUnits !== []) {
            return [$passage, new MeaningResult(MeaningOutcome::NotChecked, $threshold)];
        }

        if (array_filter($units, fn (GradedRecitation $unit) => $unit->grade === Grade::Again) === []) {
            return [$passage->withGrade(Grade::Good), new MeaningResult(MeaningOutcome::Passed, $threshold, model: $model)];
        }

        $outcome = in_array(MeaningOutcome::Unavailable, $outcomes, true) && ! in_array(MeaningOutcome::Rejected, $outcomes, true)
            ? MeaningOutcome::Unavailable
            : MeaningOutcome::Rejected;

        return [$passage, new MeaningResult($outcome, $threshold, model: $model)];
    }
}

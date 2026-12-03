<?php

namespace App\Grading;

use App\Bible\Book;
use App\Enums\Forgiveness;
use App\Enums\Strictness;
use App\Enums\WordStatus;
use App\Grading\Judge\Note;
use App\Grading\Judge\NoteKind;
use App\Grading\Judge\Verdict;
use App\Models\Unit;
use App\Recitation\RecitationPrompts;
use App\Recitation\SpokenPrompt;

/**
 * Word for word grading (§5.10), done here rather than by Claude: every word
 * of the text must be said as written. Only capitalization, punctuation,
 * number forms, words the transcriber can't tell apart, restarts, and saying
 * the reference or question aloud are let go.
 *
 * The score is the share of the text's words said right, less one for each
 * word added. Its verdicts look like Claude's, so results show the same way.
 */
final class WordForWord
{
    public function __construct(
        private RecitationGrader $grader,
        private Normalizer $normalizer,
        private SpokenPrompt $prompt,
    ) {}

    /**
     * @param  non-empty-list<Unit>  $units
     * @param  non-empty-list<string>  $texts  The words of each, in order.
     * @param  string|non-empty-list<string>  $said  One transcript for all of them, or one per card.
     * @return non-empty-list<Verdict>
     */
    public function judge(array $units, array $texts, string|array $said): array
    {
        // The threshold only sets the grader's own grade, which isn't used.
        $settings = new GradingSettings(Strictness::Verbatim, 100);

        if (is_array($said)) {
            $prompts = [];
            $answers = [];

            foreach ($units as $index => $unit) {
                [$prompts[], $answers[]] = $this->prompt->split($said[$index] ?? '', $unit->prompt, $texts[$index]);
            }

            $graded = $this->grader->gradeAnswers($texts, $answers, $settings, prompts: $prompts);
        } else {
            $transcript = $said;
            $question = '';

            if (count($units) === 1) {
                [$question, $transcript] = $this->prompt->split($said, $units[0]->prompt, $texts[0]);
            }

            $graded = $this->grader->gradePassage($texts, $transcript, $settings, book: $this->book($units[0]))->afterPrompt($question);
        }

        $verdicts = [];
        $start = 0;

        foreach ($texts as $index => $text) {
            $tokens = $this->normalizer->tokens($text, Strictness::Verbatim);
            $verdicts[] = $this->verdict(
                $graded->units[$index],
                $text,
                $tokens,
                $start,
                moved: in_array($index, $graded->outOfOrderUnits, true),
            );
            $start += count($tokens);
        }

        return $verdicts;
    }

    /**
     * @param  list<Token>  $tokens  The text's words.
     * @param  int  $start  Where this text's words start among all of them.
     */
    private function verdict(GradedRecitation $graded, string $text, array $tokens, int $start, bool $moved): Verdict
    {
        $said = implode(' ', array_filter(array_map(
            fn (WordDiff $diff) => $diff->status === WordStatus::Missing ? null : $diff->spoken,
            $graded->diffs,
        ), fn (?string $word) => $word !== null && $word !== ''));

        $notes = $this->notes($graded->diffs, $text, $tokens, $start);

        if ($moved) {
            $notes[] = new Note(NoteKind::Moved, '', '', '', false, 'Said in a different place');
        }

        $score = (int) floor($graded->accuracy);

        return new Verdict($score, $said, $this->summary($score, $said, $notes), $notes);
    }

    /**
     * One note for each run of missed, changed, or added words, in the order
     * of the text.
     *
     * @param  list<WordDiff>  $diffs
     * @param  list<Token>  $tokens
     * @return list<Note>
     */
    private function notes(array $diffs, string $text, array $tokens, int $start): array
    {
        $runs = [];
        $open = false;
        $last = -1;

        foreach ($diffs as $diff) {
            $kind = match (true) {
                $diff->status === WordStatus::Missing => NoteKind::Missed,
                $diff->status === WordStatus::Substituted => NoteKind::Changed,
                $diff->status === WordStatus::Inserted && ! in_array($diff->forgiveness, [Forgiveness::Reference, Forgiveness::Prompt], true) => NoteKind::Added,
                default => null,
            };
            $at = $diff->targetIndex === null ? null : $diff->targetIndex - $start;

            if ($kind === null) {
                $open = false;
                $last = $at ?? $last;

                continue;
            }

            $current = $open ? $runs[count($runs) - 1] : null;

            if ($current === null || $current['kind'] !== $kind || $current['counts'] !== $diff->counts || $current['forgiveness'] !== $diff->forgiveness) {
                $runs[] = ['kind' => $kind, 'from' => $at ?? $last, 'to' => $at ?? $last, 'said' => [], 'counts' => $diff->counts, 'forgiveness' => $diff->forgiveness];
                $open = true;
            }

            $index = count($runs) - 1;
            $run = $runs[$index];
            $runs[$index] = [
                'kind' => $run['kind'],
                'from' => $run['from'],
                'to' => $at ?? $run['to'],
                'said' => self::trim($diff->spoken ?? '') === '' ? $run['said'] : [...$run['said'], self::trim((string) $diff->spoken)],
                'counts' => $run['counts'],
                'forgiveness' => $run['forgiveness'],
            ];
            $last = $at ?? $last;
        }

        return array_values(array_map(fn (array $run) => $this->note($run, $text, $tokens), $runs));
    }

    /**
     * @param  array{kind: NoteKind, from: int, to: int, said: list<string>, counts: bool, forgiveness: Forgiveness|null}  $run
     * @param  list<Token>  $tokens
     */
    private function note(array $run, string $text, array $tokens): Note
    {
        // An addition is placed after the word before it, or at the start.
        $from = $run['from'];
        $to = $run['to'];
        $reference = $from < 0 ? '' : self::trim(implode(' ', array_column(array_slice($tokens, $from, $to - $from + 1), 'display')));

        return new Note(
            $run['kind'],
            $reference,
            $from < 0 ? '' : $this->context($text, $tokens, $from, $to),
            implode(' ', $run['said']),
            $run['counts'],
            match (true) {
                $run['kind'] === NoteKind::Missed => 'Not said',
                $run['kind'] === NoteKind::Changed => count($run['said']) === 1 && $to === $from ? 'Not the exact word' : 'Not the exact words',
                $run['forgiveness'] === Forgiveness::Restart => 'Starting over is fine',
                $run['forgiveness'] === Forgiveness::SelfCorrection => 'Said before the right word',
                default => 'Not in the text',
            },
        );
    }

    /**
     * The words from $from to $to, with as many words either side as it takes
     * to appear only once in the text, so the results screen can find them.
     *
     * @param  list<Token>  $tokens
     */
    private function context(string $text, array $tokens, int $from, int $to): string
    {
        $folded = self::fold($text);

        for ($around = 0; $around <= count($tokens); $around++) {
            $first = max(0, $from - $around);
            $context = implode(' ', array_column(array_slice($tokens, $first, min(count($tokens), $to + $around + 1) - $first), 'display'));

            if (substr_count($folded, self::fold($context)) <= 1) {
                return self::trim($context);
            }
        }

        return self::trim($text);
    }

    /**
     * @param  list<Note>  $notes
     */
    private function summary(int $score, string $said, array $notes): string
    {
        if ($said === '') {
            return 'Not recited.';
        }

        if ($score === 100) {
            return 'Word for word.';
        }

        $counts = ['changed' => 0, 'missed' => 0, 'added' => 0];

        foreach ($notes as $note) {
            if ($note->counts && $note->kind !== NoteKind::Moved) {
                $counts[$note->kind->value] += max(1, str_word_count($note->kind === NoteKind::Changed || $note->kind === NoteKind::Missed ? $note->reference : $note->said));
            }
        }

        $parts = array_map(fn (string $kind, int $count) => "{$count} {$kind}", array_keys($counts), $counts);
        $parts = array_values(array_filter($parts, fn (string $part) => ! str_starts_with($part, '0 ')));
        $total = array_sum($counts);

        return $total === 0 ? 'Close.' : ($total === 1 ? '1 word' : "{$total} words").' to fix: '.implode(', ', $parts).'.';
    }

    /**
     * What the results screen ignores when finding words: case, spacing, and
     * punctuation (resources/js/lib/marks.ts).
     */
    private static function fold(string $text): string
    {
        return mb_strtolower((string) preg_replace('/[\s.,;:!?"\'()\[\]—–\-“”‘’]/u', '', $text));
    }

    private static function trim(string $text): string
    {
        return (string) preg_replace('/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/u', '', $text);
    }

    private function book(Unit $unit): ?Book
    {
        return $unit->book ?? RecitationPrompts::reference($unit)?->book;
    }
}

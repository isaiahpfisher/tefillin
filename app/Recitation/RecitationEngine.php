<?php

namespace App\Recitation;

use App\Bible\Book;
use App\Enums\Strictness;
use App\Grading\GradedPassage;
use App\Grading\GradedRecitation;
use App\Grading\Meaning\SemanticVerseChecker;
use App\Grading\Normalizer;
use App\Grading\RecitationGrader;
use App\Library\MissingUnitText;
use App\Models\Attempt;
use App\Models\RecitationSession;
use App\Models\Unit;
use App\Scheduling\RecordAttempt;
use App\Services\Esv\EsvRequestFailed;
use App\Services\Transcription\Transcriber;
use App\Services\Transcription\Transcript;
use App\Services\Transcription\TranscriptionFailed;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\File\File;

/**
 * What happens to a session once it's started: live judgments, hints, and the
 * final grade (§5.5, §5.9). Audio is only passed through to the transcriber.
 */
class RecitationEngine
{
    public function __construct(
        private Transcriber $transcriber,
        private RecitationGrader $grader,
        private Normalizer $normalizer,
        private SessionText $text,
        private RecordAttempt $recorder,
        private UsageQuota $quota,
        private SemanticVerseChecker $meaning,
        private SpokenPrompt $prompt,
    ) {}

    /**
     * Judge what the live stream has heard so far. The browser sends the text,
     * so it's trusted only for display and hint position, never the grade (§5.9).
     *
     * @param  int|null  $card  The card being answered, if they're answered one at a time.
     * @return array{judgments: list<array{status: string, text?: string}>, reached_end: bool}
     *
     * @throws EsvRequestFailed
     * @throws MissingUnitText
     */
    public function live(RecitationSession $session, string $transcript, ?int $card = null): array
    {
        $graded = $this->gradeSoFar($session, $transcript, $card);
        $position = LiveFeedback::position($graded);

        $session->update(['position' => $this->cardStart($session, $card) + $position]);

        return [
            'judgments' => LiveFeedback::judgments($graded),
            'reached_end' => $position >= $graded->targetWords,
        ];
    }

    /**
     * Reveal the next word, which then counts as missed (§5.5). Without
     * working live feedback there's no recent position, so the browser sends
     * what's been recorded. Transcribing it uses the daily allowance (§5.9).
     * If that fails or the allowance is gone, the last known position is used.
     *
     * @param  int|null  $card  The card being answered. Hints never go past it.
     * @return array{word: string|null}
     *
     * @throws EsvRequestFailed
     * @throws MissingUnitText
     */
    public function hint(RecitationSession $session, ?File $audio, ?int $card = null): array
    {
        $texts = $this->texts($session);
        $start = $this->cardStart($session, $card);

        if ($audio !== null && ! $this->quota->isExhausted($session->user)) {
            try {
                $transcript = $this->transcriber->transcribe($audio, Vocabulary::from($card === null ? $texts : [$texts[$card]]));

                $this->quota->record($session->user, $transcript->durationSeconds);
                $session->position = $start + LiveFeedback::position($this->gradeSoFar($session, $transcript->text, $card));
            } catch (TranscriptionFailed) {
                // The hint matters more than a fresher position.
            }
        }

        $tokens = [];

        foreach ($card === null ? $texts : array_slice($texts, 0, $card + 1) as $text) {
            array_push($tokens, ...$this->normalizer->tokens($text, $session->strictness));
        }

        $hinted = $session->hinted;
        $next = max($start, $session->position, $hinted === [] ? 0 : max($hinted) + 1);

        // Skip the silent second half of an expanded contraction.
        while (isset($tokens[$next]) && $tokens[$next]->display === '') {
            $next++;
        }

        if (! isset($tokens[$next])) {
            $session->save();

            return ['word' => null];
        }

        $word = $tokens[$next]->display;
        $hinted[] = $next;

        while (isset($tokens[$next + 1]) && $tokens[$next + 1]->display === '') {
            $hinted[] = ++$next;
        }

        $session->hinted = $hinted;
        $session->save();

        return ['word' => $word];
    }

    /**
     * Keep what was said for one card. Nothing is graded until finishAnswers(),
     * and sending the same answer again changes nothing, so retries are safe.
     *
     * @param  File|null  $audio  Null if the user didn't know the answer.
     *
     * @throws TranscriptionFailed
     * @throws EsvRequestFailed
     * @throws MissingUnitText
     */
    public function answer(RecitationSession $session, int $card, ?File $audio): void
    {
        if (isset($session->answers[$card])) {
            return;
        }

        $transcript = $audio === null
            ? new Transcript('', 0)
            : $this->transcriber->transcribe($audio, Vocabulary::from([$this->texts($session)[$card]]));

        // Answers are sent while the next one is recorded, so two can arrive at once.
        DB::transaction(function () use ($session, $card, $transcript) {
            $current = RecitationSession::lockForUpdate()->findOrFail($session->id);
            $answers = $current->answers ?? [];

            if ($current->isCompleted() || isset($answers[$card])) {
                return;
            }

            $answers[$card] = ['text' => $transcript->text, 'seconds' => $transcript->durationSeconds];
            $current->update(['answers' => $answers]);
            $this->quota->record($current->user, $transcript->durationSeconds);
        });
    }

    /**
     * Grade the cards that were answered. If the user stopped early, the cards
     * they didn't reach aren't graded, and neither is the passage as a whole.
     * Like finish(), this is safe to call again.
     *
     * @param  int  $answered  How many cards the browser says were answered, from the first.
     *
     * @throws AnswersMissing
     * @throws EsvRequestFailed
     * @throws MissingUnitText
     */
    public function finishAnswers(RecitationSession $session, int $answered): RecitationSession
    {
        if ($session->isCompleted()) {
            return $session;
        }

        $units = $session->units();
        $texts = $this->texts($session);
        $said = [];

        foreach ($units as $card => $unit) {
            if ($card >= $answered) {
                break;
            }

            $text = $session->answers[$card]['text'] ?? throw new AnswersMissing;
            $said[] = ['unit' => $unit, 'target' => $texts[$card], 'text' => $text];
        }

        if ($said === [] || count($said) !== $answered) {
            throw new AnswersMissing;
        }

        $split = array_map(fn (array $answer) => $this->prompt->split($answer['text'], $answer['unit']->prompt, $answer['target']), $said);

        return $this->record(
            $session,
            $this->grader->gradeAnswers(
                array_column($said, 'target'),
                array_column($split, 1),
                $session->settings(),
                $session->hinted,
                array_column($split, 0),
            ),
            array_column($said, 'unit'),
            array_column($said, 'target'),
            array_column($said, 'text'),
            unanswered: count($units) - $answered,
        );
    }

    /**
     * Grade the complete recording. Calling this again after it has succeeded
     * changes nothing, so a retry after a lost response is safe.
     *
     * @throws TranscriptionFailed
     * @throws EsvRequestFailed
     * @throws MissingUnitText
     */
    public function finish(RecitationSession $session, File $audio): RecitationSession
    {
        if ($session->isCompleted()) {
            return $session;
        }

        $units = $session->units();
        $texts = $this->texts($session);
        $transcript = $this->transcriber->transcribe($audio, Vocabulary::from($texts));
        [$prompt, $said] = $this->splitPrompt($units, $texts, $transcript->text);

        return $this->record(
            $session,
            $this->grader->gradePassage($texts, $said, $session->settings(), $session->hinted, $this->book($units[0]))->afterPrompt($prompt),
            $units,
            $texts,
            $transcript->text,
            seconds: $transcript->durationSeconds,
        );
    }

    /**
     * @param  non-empty-list<Unit>  $units
     * @param  non-empty-list<string>  $texts
     * @param  string|non-empty-list<string>  $said  What was said, or what was said for each unit.
     * @param  float  $seconds  Audio that hasn't been counted towards the daily allowance yet.
     * @param  int  $unanswered  How many cards were left when the user stopped early.
     */
    private function record(RecitationSession $session, GradedPassage $graded, array $units, array $texts, string|array $said, float $seconds = 0, int $unanswered = 0): RecitationSession
    {
        // Only the final grade checks meaning; live judgments stay word for word.
        $meaning = $session->strictness === Strictness::Meaning
            ? $this->meaning->check($graded, $texts, $session->hinted, $units[0]->translation?->code, $this->book($units[0]))
            : null;
        $graded = $meaning->graded ?? $graded;

        return DB::transaction(function () use ($session, $graded, $units, $texts, $said, $seconds, $unanswered, $meaning) {
            $current = RecitationSession::lockForUpdate()->findOrFail($session->id);

            if ($current->isCompleted()) {
                return $current;
            }

            $settings = $current->settings();
            $passage = $unanswered === 0 ? $current->passage : null;

            $attempts = $passage !== null
                ? [$this->recorder->forPassage($passage, $units, $graded, $settings, $texts, is_string($said) ? $said : implode("\n", $said), meaning: $meaning)]
                : array_map(
                    fn (Unit $unit, int $index): Attempt => $this->recorder->forUnit($unit, $graded->units[$index], $settings, $texts[$index], is_string($said) ? $said : $said[$index], meaning: $meaning?->units[$index]),
                    $units,
                    array_keys($units),
                );

            if ($seconds > 0) {
                $this->quota->record($current->user, $seconds);
            }

            $current->update([
                // Kept only until they're graded.
                ...($current->answers === null ? [] : ['answers' => null]),
                'attempt_ids' => array_map(fn (Attempt $attempt) => $attempt->id, $attempts),
                'outcome' => ['skipped' => $graded->skippedUnits, 'out_of_order' => $graded->outOfOrderUnits, 'unanswered' => $unanswered],
                'completed_at' => now(),
            ]);

            $this->text->forget($current);

            return $current;
        });
    }

    /**
     * Grade what's been said so far, against one card if there is one.
     *
     * @throws EsvRequestFailed
     * @throws MissingUnitText
     */
    private function gradeSoFar(RecitationSession $session, string $transcript, ?int $card): GradedRecitation
    {
        $units = $session->units();
        $texts = $this->texts($session);
        $start = $this->cardStart($session, $card);

        if ($card !== null) {
            $units = [$units[$card]];
            $texts = [$texts[$card]];
        }

        [$prompt, $said] = $this->splitPrompt($units, $texts, $transcript, inProgress: true);

        return $this->grader->gradePassage(
            $texts,
            $said,
            $session->settings(),
            array_map(fn (int $hint) => $hint - $start, $session->hinted),
            $this->book($units[0]),
            inProgress: true,
        )->afterPrompt($prompt)->passage;
    }

    /**
     * What was said of the question, and what was said after it. Only one
     * unit's question can be told apart from its answer.
     *
     * @param  non-empty-list<Unit>  $units
     * @param  non-empty-list<string>  $texts
     * @return array{string, string}
     */
    private function splitPrompt(array $units, array $texts, string $transcript, bool $inProgress = false): array
    {
        return count($units) === 1
            ? $this->prompt->split($transcript, $units[0]->prompt, $texts[0], $inProgress)
            : ['', $transcript];
    }

    /**
     * How many of the session's words come before this card.
     *
     * @throws EsvRequestFailed
     * @throws MissingUnitText
     */
    private function cardStart(RecitationSession $session, ?int $card): int
    {
        $start = 0;

        foreach ($card === null ? [] : array_slice($this->texts($session), 0, $card) as $text) {
            $start += count($this->normalizer->tokens($text, $session->strictness));
        }

        return $start;
    }

    /**
     * @return non-empty-list<string>
     *
     * @throws EsvRequestFailed
     * @throws MissingUnitText
     */
    private function texts(RecitationSession $session): array
    {
        return $this->text->for($session, $session->units());
    }

    /**
     * The book whose reference the user might say aloud (§6.2).
     */
    private function book(Unit $unit): ?Book
    {
        return $unit->book ?? RecitationPrompts::reference($unit)?->book;
    }
}

<?php

namespace App\Recitation;

use App\Bible\Book;
use App\Enums\GradingMode;
use App\Enums\Strictness;
use App\Grading\GradedRecitation;
use App\Grading\Judge\JudgingFailed;
use App\Grading\Judge\RecitationJudge;
use App\Grading\Judge\Verdict;
use App\Grading\Normalizer;
use App\Grading\RecitationGrader;
use App\Grading\Token;
use App\Grading\WordForWord;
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
 * What happens to a session once it's started: following along live, hints,
 * and the final grade (§5.5, §5.9). Audio is only passed through to the
 * transcriber, and the transcript to the judge.
 *
 * Following along matches words to the text so the screen knows how far the
 * user has got. Grading happens once, at the end: word for word here, or for
 * meaning by Claude.
 */
class RecitationEngine
{
    public function __construct(
        private Transcriber $transcriber,
        private RecitationGrader $follower,
        private Normalizer $normalizer,
        private SessionText $text,
        private RecordAttempt $recorder,
        private UsageQuota $quota,
        private RecitationJudge $judge,
        private WordForWord $wordForWord,
        private SpokenPrompt $prompt,
    ) {}

    /**
     * How far the live stream has got. The browser sends the text, so it's
     * trusted only for the progress line, auto-end and the hint position
     * (§5.9). Nothing about the text itself is returned.
     *
     * @param  int|null  $card  The card being answered, if they're answered one at a time.
     * @return array{progress: float, reached_end: bool}
     *
     * @throws EsvRequestFailed
     * @throws MissingUnitText
     */
    public function live(RecitationSession $session, string $transcript, ?int $card = null): array
    {
        $followed = $this->followSoFar($session, $transcript, $card);
        $position = LiveFeedback::position($followed);

        $session->update(['position' => $this->cardStart($session, $card) + $position]);

        return [
            'progress' => round(min(1, $position / max(1, $followed->targetWords)), 3),
            'reached_end' => $position >= $followed->targetWords,
        ];
    }

    /**
     * Reveal the next word, which then counts against the score (§5.5).
     * Without working live feedback there's no recent position, so the browser
     * sends what's been recorded. Transcribing it uses the daily allowance
     * (§5.9). If that fails or the allowance is gone, the last known position
     * is used.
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
                $session->position = $start + LiveFeedback::position($this->followSoFar($session, $transcript->text, $card));
            } catch (TranscriptionFailed) {
                // The hint matters more than a fresher position.
            }
        }

        $tokens = $this->tokens($card === null ? $texts : array_slice($texts, 0, $card + 1));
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
     * they didn't reach aren't graded. Like finish(), this is safe to call again.
     *
     * @param  int  $answered  How many cards the browser says were answered, from the first.
     *
     * @throws AnswersMissing
     * @throws JudgingFailed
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

        foreach (array_keys($units) as $card) {
            if ($card >= $answered) {
                break;
            }

            $said[] = $session->answers[$card]['text'] ?? throw new AnswersMissing;
        }

        $units = array_slice($units, 0, $answered);
        $texts = array_slice($texts, 0, $answered);

        if ($units === [] || $texts === [] || $said === [] || count($said) !== $answered) {
            throw new AnswersMissing;
        }

        return $this->record($session, $units, $texts, $this->grade($session, $units, $texts, $said), unanswered: count($session->unit_ids) - $answered);
    }

    /**
     * Grade the complete recording. The transcript is kept until it's graded,
     * so if grading fails, trying again doesn't transcribe or count it twice.
     * Calling this again after it has succeeded changes nothing.
     *
     * @throws TranscriptionFailed
     * @throws JudgingFailed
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

        if ($session->transcript === null) {
            $transcript = $this->transcriber->transcribe($audio, Vocabulary::from($texts));

            DB::transaction(function () use ($session, $transcript) {
                $session->update(['transcript' => $transcript->text]);
                $this->quota->record($session->user, $transcript->durationSeconds);
            });
        }

        return $this->record($session, $units, $texts, $this->grade($session, $units, $texts, (string) $session->transcript));
    }

    /**
     * @param  non-empty-list<Unit>  $units
     * @param  non-empty-list<string>  $texts
     * @param  non-empty-list<Verdict>  $verdicts
     * @param  int  $unanswered  How many cards were left when the user stopped early.
     */
    private function record(RecitationSession $session, array $units, array $texts, array $verdicts, int $unanswered = 0): RecitationSession
    {
        $hinted = $this->hintedWords($session, $texts);

        return DB::transaction(function () use ($session, $units, $texts, $verdicts, $unanswered, $hinted) {
            $current = RecitationSession::lockForUpdate()->findOrFail($session->id);

            if ($current->isCompleted()) {
                return $current;
            }

            $attempts = [];
            $skipped = [];

            foreach ($units as $index => $unit) {
                $verdict = $verdicts[$index];
                $words = max(1, count($this->tokens([$texts[$index]])));

                // Each hinted word costs its share of the verse or card (§5.5).
                $score = max(0, $verdict->score - 100 * count($hinted[$index]) / $words);

                if ($verdict->said === '' && $verdict->score === 0) {
                    $skipped[] = $index;
                }

                $attempts[] = $this->recorder->forUnit($unit, $verdict, $score, $current->threshold, $texts[$index], $hinted[$index]);
            }

            $current->update([
                // Kept only until they're graded.
                'answers' => null,
                'transcript' => null,
                'attempt_ids' => array_map(fn (Attempt $attempt) => $attempt->id, $attempts),
                'outcome' => ['skipped' => $skipped, 'unanswered' => $unanswered],
                'completed_at' => now(),
            ]);

            $this->text->forget($current);

            return $current;
        });
    }

    /**
     * Word for word is graded here, word by word. Only Meaning goes to Claude
     * (§5.10).
     *
     * @param  non-empty-list<Unit>  $units
     * @param  non-empty-list<string>  $texts
     * @param  string|non-empty-list<string>  $said
     * @return non-empty-list<Verdict>
     *
     * @throws JudgingFailed
     */
    private function grade(RecitationSession $session, array $units, array $texts, string|array $said): array
    {
        return $session->grading_mode === GradingMode::Meaning
            ? $this->judge->judge($this->items($units, $texts), $said)
            : $this->wordForWord->judge($units, $texts, $said);
    }

    /**
     * What the judge is told about each verse or card: how it was labelled on
     * screen, and its words.
     *
     * @param  non-empty-list<Unit>  $units
     * @param  non-empty-list<string>  $texts
     * @return non-empty-list<array{label: string, text: string}>
     */
    private function items(array $units, array $texts): array
    {
        return array_map(function (Unit $unit, string $text) {
            $label = RecitationPrompts::forUnit($unit);
            $code = $unit->translationCode();

            return ['label' => $code === null ? $label : "{$label} ({$code})", 'text' => $text];
        }, $units, $texts);
    }

    /**
     * The words revealed by hints, for each unit.
     *
     * @param  non-empty-list<string>  $texts
     * @return list<list<string>>
     */
    private function hintedWords(RecitationSession $session, array $texts): array
    {
        $words = [];
        $start = 0;

        foreach ($texts as $text) {
            $tokens = $this->tokens([$text]);
            $mine = [];

            foreach ($session->hinted as $index) {
                $display = $tokens[$index - $start]->display ?? '';

                if ($index >= $start && $display !== '') {
                    $mine[] = $display;
                }
            }

            $words[] = $mine;
            $start += count($tokens);
        }

        return $words;
    }

    /**
     * Follow what's been said so far, against one card if there is one.
     *
     * @throws EsvRequestFailed
     * @throws MissingUnitText
     */
    private function followSoFar(RecitationSession $session, string $transcript, ?int $card): GradedRecitation
    {
        $units = $session->units();
        $texts = $this->texts($session);
        $start = $this->cardStart($session, $card);

        if ($card !== null) {
            $units = [$units[$card]];
            $texts = [$texts[$card]];
        }

        // A question read aloud isn't the start of the answer.
        $said = count($units) === 1
            ? $this->prompt->split($transcript, $units[0]->prompt, $texts[0], inProgress: true)[1]
            : $transcript;

        return $this->follower->gradePassage(
            $texts,
            $said,
            $session->settings(),
            array_map(fn (int $hint) => $hint - $start, $session->hinted),
            $this->book($units[0]),
            inProgress: true,
        )->passage;
    }

    /**
     * How many of the session's words come before this card.
     *
     * @throws EsvRequestFailed
     * @throws MissingUnitText
     */
    private function cardStart(RecitationSession $session, ?int $card): int
    {
        return $card === null ? 0 : count($this->tokens(array_slice($this->texts($session), 0, $card)));
    }

    /**
     * @param  list<string>  $texts
     * @return list<Token>
     */
    private function tokens(array $texts): array
    {
        $tokens = [];

        foreach ($texts as $text) {
            array_push($tokens, ...$this->normalizer->tokens($text, Strictness::Standard));
        }

        return $tokens;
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

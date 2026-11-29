<?php

namespace App\Recitation;

use App\Enums\Strictness;
use App\Grading\GradedPassage;
use App\Grading\Meaning\SemanticVerseChecker;
use App\Grading\Normalizer;
use App\Grading\RecitationGrader;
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
    ) {}

    /**
     * Judge what the live stream has heard so far. The browser sends the text,
     * so it's trusted only for display and hint position, never the grade (§5.9).
     *
     * @return array{judgments: list<array{status: string, text?: string}>, reached_end: bool}
     *
     * @throws EsvRequestFailed
     */
    public function live(RecitationSession $session, string $transcript): array
    {
        $units = $session->units();
        $graded = $this->gradeText($session, $units, $this->text->for($session, $units), $transcript);
        $position = LiveFeedback::position($graded->passage);

        $session->update(['position' => $position]);

        return [
            'judgments' => LiveFeedback::judgments($graded->passage),
            'reached_end' => $position >= $graded->passage->targetWords,
        ];
    }

    /**
     * Reveal the next word, which then counts as missed (§5.5). With live
     * feedback off there's no recent position, so the browser can send what's
     * been recorded; if that fails the last known position is used.
     *
     * @return array{word: string|null}
     *
     * @throws EsvRequestFailed
     */
    public function hint(RecitationSession $session, ?File $audio): array
    {
        if ($audio !== null) {
            try {
                $session->position = LiveFeedback::position($this->gradeAudio($session, $audio)[0]->passage);
            } catch (TranscriptionFailed) {
                // The hint matters more than a fresher position.
            }
        }

        $tokens = [];

        foreach ($this->text->for($session, $session->units()) as $text) {
            array_push($tokens, ...$this->normalizer->tokens($text, $session->strictness));
        }

        $hinted = $session->hinted;
        $next = max($session->position, $hinted === [] ? 0 : max($hinted) + 1);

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
     * Grade the complete recording. Calling this again after it has succeeded
     * changes nothing, so a retry after a lost response is safe.
     *
     * @throws TranscriptionFailed
     * @throws EsvRequestFailed
     */
    public function finish(RecitationSession $session, File $audio): RecitationSession
    {
        if ($session->isCompleted()) {
            return $session;
        }

        [$graded, $transcript, $units, $texts] = $this->gradeAudio($session, $audio);

        // Only the final grade checks meaning; live judgments stay word for word.
        $meaning = $session->strictness === Strictness::Meaning
            ? $this->meaning->check($graded, $texts, $session->hinted, $units[0]->translation?->code)
            : null;
        $graded = $meaning->graded ?? $graded;

        return DB::transaction(function () use ($session, $graded, $transcript, $units, $texts, $meaning) {
            $current = RecitationSession::lockForUpdate()->findOrFail($session->id);

            if ($current->isCompleted()) {
                return $current;
            }

            $settings = $current->settings();
            $passage = $current->passage;

            $attempts = $passage !== null
                ? [$this->recorder->forPassage($passage, $units, $graded, $settings, $texts, $transcript->text, meaning: $meaning)]
                : array_map(
                    fn (Unit $unit, int $index): Attempt => $this->recorder->forUnit($unit, $graded->units[$index], $settings, $texts[$index], $transcript->text, meaning: $meaning?->units[$index]),
                    $units,
                    array_keys($units),
                );

            $this->quota->record($current->user, $transcript->durationSeconds);

            $current->update([
                'attempt_ids' => array_map(fn (Attempt $attempt) => $attempt->id, $attempts),
                'outcome' => ['skipped' => $graded->skippedUnits, 'out_of_order' => $graded->outOfOrderUnits],
                'completed_at' => now(),
            ]);

            $this->text->forget($current);

            return $current;
        });
    }

    /**
     * @return array{GradedPassage, Transcript, list<Unit>, non-empty-list<string>}
     *
     * @throws TranscriptionFailed
     * @throws EsvRequestFailed
     */
    private function gradeAudio(RecitationSession $session, File $audio): array
    {
        $units = $session->units();
        $texts = $this->text->for($session, $units);

        $transcript = $this->transcriber->transcribe($audio, Vocabulary::from($texts));

        return [$this->gradeText($session, $units, $texts, $transcript->text), $transcript, $units, $texts];
    }

    /**
     * @param  list<Unit>  $units
     * @param  list<string>  $texts
     *
     * @throws EsvRequestFailed
     */
    private function gradeText(RecitationSession $session, array $units, array $texts, string $transcript): GradedPassage
    {
        /** @var non-empty-list<string> $texts */
        return $this->grader->gradePassage($texts, $transcript, $session->settings(), $session->hinted, $units[0]->book);
    }
}

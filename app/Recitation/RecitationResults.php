<?php

namespace App\Recitation;

use App\Models\Attempt;
use App\Models\Passage;
use App\Models\RecitationSession;
use App\Models\Unit;
use App\Models\User;

/**
 * The results screen (§6.5). The recitation is over, so unlike everything
 * else in this namespace it includes the target text.
 */
class RecitationResults
{
    public function __construct(private UsageQuota $quota) {}

    /**
     * @return array<string, mixed>
     */
    public function for(RecitationSession $session, User $user): array
    {
        $attempts = Attempt::with('attemptable')->whereIn('id', $session->attempt_ids ?? [])->orderBy('id')->get();
        $passageAttempt = $attempts->first(fn (Attempt $attempt) => $attempt->attemptable instanceof Passage);
        $unitAttempts = $passageAttempt !== null
            ? $passageAttempt->unitAttempts()->with('attemptable')->orderBy('id')->get()
            : $attempts;
        $outcome = $session->outcome ?? ['skipped' => [], 'out_of_order' => []];

        return [
            'id' => $session->id,
            'is_esv' => $session->units()[0]->isEsv(),
            'translation' => $session->units()[0]->translationCode(),
            'passage' => $passageAttempt === null ? null : $this->attempt($passageAttempt),
            'units' => $unitAttempts->values()->map(fn (Attempt $attempt, int $index) => [
                ...$this->attempt($attempt),
                'skipped' => in_array($index, $outcome['skipped'], true),
                'out_of_order' => in_array($index, $outcome['out_of_order'], true),
            ])->all(),
            // Cards left when the user stopped early. They aren't graded.
            'unanswered' => $outcome['unanswered'] ?? 0,
            'usage' => $this->quota->summary($user),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function attempt(Attempt $attempt): array
    {
        $item = $attempt->attemptable;

        return [
            'label' => match (true) {
                $item instanceof Passage => $item->label(),
                $item instanceof Unit => RecitationPrompts::forUnit($item),
                default => null,
            },
            // A card's question, and where it's from.
            'prompt' => $item instanceof Unit ? RecitationPrompts::question($item) : null,
            'source' => $item instanceof Unit && ! $item->isScripture() ? RecitationPrompts::source($item) : null,
            'accuracy' => round($attempt->accuracy, 1),
            'grade' => $attempt->grade->value,
            'errors' => $attempt->errors,
            'target_words' => $attempt->target_words,
            'words' => $attempt->word_diffs,
            'strictness' => $attempt->strictness->value,
            'threshold' => $attempt->threshold,
            'meaning' => $attempt->meaning,
            'next_due_on' => $item instanceof Passage || $item instanceof Unit ? $item->reviewState?->due_on : null,
        ];
    }
}

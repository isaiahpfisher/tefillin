<?php

namespace App\Recitation;

use App\Enums\Grade;
use App\Library\MissingUnitText;
use App\Library\UnitText;
use App\Models\Attempt;
use App\Models\RecitationSession;
use App\Models\Unit;
use App\Models\User;
use App\Services\Esv\EsvRequestFailed;

/**
 * The results screen (§6.5). The recitation is over, so unlike everything
 * else in this namespace it includes the text.
 */
class RecitationResults
{
    public function __construct(
        private UsageQuota $quota,
        private UnitText $text,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function for(RecitationSession $session, User $user): array
    {
        $attempts = Attempt::with('attemptable.translation', 'attemptable.section.document')
            ->whereIn('id', $session->attempt_ids ?? [])
            ->orderBy('id')
            ->get();
        $units = $attempts->map(fn (Attempt $attempt) => $attempt->attemptable)->filter(fn ($unit) => $unit instanceof Unit);
        $outcome = $session->outcome ?? ['skipped' => []];
        $texts = $this->texts($attempts->all());

        $words = 0;
        $weighted = 0.0;

        foreach ($attempts as $attempt) {
            $count = max(1, str_word_count((string) ($texts[$attempt->id] ?? '')));
            $words += $count;
            $weighted += $attempt->accuracy * $count;
        }

        $score = $words === 0 ? 0 : round($weighted / $words, 1);
        $first = $units->first();

        return [
            'id' => $session->id,
            'title' => RecitationPrompts::title(array_values($units->all())),
            'is_esv' => $first?->isEsv() ?? false,
            'translation' => $first?->translationCode(),
            'source' => $first !== null && ! $first->isScripture() ? RecitationPrompts::source($first) : null,
            'threshold' => $session->threshold,
            'grading' => ['mode' => $session->grading_mode->value, 'label' => $session->grading_mode->label()],
            'score' => $score,
            'grade' => Grade::forScore($score, $session->threshold)->value,
            'units' => $attempts->values()->map(fn (Attempt $attempt, int $index) => [
                ...$this->attempt($attempt, $texts[$attempt->id] ?? null),
                'skipped' => in_array($index, $outcome['skipped'], true),
            ])->all(),
            // Cards left when the user stopped early. They aren't graded.
            'unanswered' => $outcome['unanswered'] ?? 0,
            'usage' => $this->quota->summary($user),
        ];
    }

    /**
     * One verse or card's result, as the results screen and history show it.
     *
     * @return array<string, mixed>
     */
    public function attempt(Attempt $attempt, ?string $text): array
    {
        $unit = $attempt->attemptable;

        return [
            'attempt_id' => $attempt->id,
            'unit_id' => $unit instanceof Unit ? $unit->id : null,
            'label' => $unit instanceof Unit ? RecitationPrompts::forUnit($unit) : 'Removed',
            // A card's question.
            'prompt' => $unit instanceof Unit ? RecitationPrompts::question($unit) : null,
            'text' => $text,
            'said' => $attempt->transcript ?? '',
            'score' => round($attempt->accuracy),
            'grade' => $attempt->grade->value,
            'threshold' => $attempt->threshold,
            'summary' => $attempt->summary,
            'heresy' => $attempt->heresy,
            'notes' => $attempt->notes ?? [],
            'hinted' => $attempt->hinted ?? [],
            'practiced_on' => $attempt->practiced_on,
            'next_due_on' => $unit instanceof Unit ? $unit->reviewState?->due_on : null,
            // What this recitation did to the schedule (§3.2). A second
            // recitation the same day doesn't count, and leaves it alone.
            'counted' => $attempt->counted,
            'interval_before' => $attempt->interval_before,
            'interval_after' => $attempt->interval_after,
        ];
    }

    /**
     * The text each attempt was graded against. ESV text isn't kept, so it's
     * fetched again to show here (§4.3). If it can't be, the notes still show
     * what differed.
     *
     * @param  array<int, Attempt>  $attempts
     * @return array<int, string|null> By attempt id.
     */
    public function texts(array $attempts): array
    {
        $texts = [];
        $esv = [];

        foreach ($attempts as $attempt) {
            $texts[$attempt->id] = $attempt->target_text;

            if ($attempt->target_text === null && $attempt->attemptable instanceof Unit) {
                $esv[$attempt->id] = $attempt->attemptable;
            }
        }

        if ($esv !== []) {
            try {
                $fetched = $this->text->forUnits(array_values($esv));

                foreach ($esv as $id => $unit) {
                    $texts[$id] = $fetched[$unit->id] ?? null;
                }
            } catch (EsvRequestFailed|MissingUnitText) {
                // Shown without the text.
            }
        }

        return $texts;
    }
}

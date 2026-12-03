<?php

namespace App\Recitation;

use App\Library\MissingUnitText;
use App\Models\RecitationSession;
use App\Models\Unit;
use App\Models\User;
use App\Services\Esv\EsvRequestFailed;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Starts a recitation of verses from one chapter, or cards from one section
 * of a text (§6.1). It's graded against the user's passing score.
 */
class StartRecitation
{
    public function __construct(
        private UsageQuota $quota,
        private SessionText $text,
    ) {}

    /**
     * @param  list<int>  $unitIds
     *
     * @throws QuotaExhausted
     * @throws EsvRequestFailed
     * @throws MissingUnitText
     */
    public function __invoke(User $user, array $unitIds): RecitationSession
    {
        if ($this->quota->isExhausted($user)) {
            throw new QuotaExhausted('You’ve used today’s transcription allowance. It resets at 4:00 AM.');
        }

        $units = $this->units($user, $unitIds);

        $session = RecitationSession::create([
            'user_id' => $user->id,
            'unit_ids' => array_map(fn (Unit $unit) => $unit->id, $units),
            'threshold' => $user->threshold,
            'grading_mode' => $user->grading_mode,
            'hinted' => [],
        ]);

        // Fail now rather than mid-recitation if the text can't be loaded.
        try {
            $this->text->for($session, $session->units());
        } catch (Throwable $e) {
            $session->delete();

            throw $e;
        }

        return $session;
    }

    /**
     * What a session would cover, in order. Throws if it isn't the user's to recite.
     *
     * @param  list<int>  $unitIds
     * @return non-empty-list<Unit>
     */
    public function units(User $user, array $unitIds): array
    {
        $units = $user->units()->active()->whereIn('id', $unitIds)->with(['translation', 'section.document'])->get();

        if ($units->isEmpty()) {
            throw ValidationException::withMessages(['unit_ids' => __('There’s nothing to recite.')]);
        }

        if ($units->count() !== count(array_unique($unitIds))) {
            throw ValidationException::withMessages(['unit_ids' => __('Those aren’t all in your library.')]);
        }

        $scopes = $units->map(fn (Unit $unit) => $unit->section_id !== null
            ? "section:{$unit->section_id}"
            : "chapter:{$unit->translation_id}:{$unit->book?->value}:{$unit->chapter}")->unique();

        if ($scopes->count() > 1) {
            throw ValidationException::withMessages(['unit_ids' => __('A recitation covers at most one chapter or section.')]);
        }

        /** @var non-empty-list<Unit> */
        return array_values($units->sortBy(fn (Unit $unit) => $unit->section_id !== null ? $unit->position : $unit->verse)->all());
    }
}

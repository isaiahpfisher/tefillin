<?php

namespace App\Recitation;

use App\Grading\GradingSettings;
use App\Grading\GradingSettingsResolver;
use App\Models\Collection;
use App\Models\Passage;
use App\Models\RecitationSession;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Starts a due run, passage review, or free practice session (§6.1).
 *
 * The whole session is graded with one strictness, so a run of units in
 * different collections uses the strictest settings among them.
 */
class StartRecitation
{
    public function __construct(
        private GradingSettingsResolver $resolver,
        private UsageQuota $quota,
        private SessionText $text,
    ) {}

    /**
     * @param  list<int>  $unitIds  Ignored when a passage is given.
     *
     * @throws QuotaExhausted
     */
    public function __invoke(User $user, ?int $passageId, array $unitIds, ?int $collectionId): RecitationSession
    {
        if ($this->quota->isExhausted($user)) {
            throw new QuotaExhausted('You’ve used today’s transcription allowance. It resets at 4:00 AM.');
        }

        $collection = $collectionId === null ? null : $user->collections()->whereKey($collectionId)->first();

        if ($collectionId !== null && $collection === null) {
            throw ValidationException::withMessages(['collection_id' => __('That collection doesn’t exist.')]);
        }

        $passage = null;

        if ($passageId !== null) {
            $passage = $user->passages()->active()->whereKey($passageId)->first()
                ?? throw ValidationException::withMessages(['passage_id' => __('That passage doesn’t exist.')]);
            $units = array_values($passage->units->all());
            $settings = $this->resolver->forPassage($passage, $collection);
        } else {
            $units = $this->unitsInOrder($user, $unitIds);
            $settings = $this->strictestFor($units, $collection);
        }

        if ($units === []) {
            throw ValidationException::withMessages(['unit_ids' => __('There’s nothing to recite.')]);
        }

        $session = RecitationSession::create([
            'user_id' => $user->id,
            'passage_id' => $passage?->id,
            'unit_ids' => array_map(fn (Unit $unit) => $unit->id, $units),
            'strictness' => $settings->strictness,
            'threshold' => $settings->threshold,
            'hinted' => [],
        ]);

        // Fail now rather than mid-recitation if the text can't be loaded.
        $this->text->for($session, $session->units());

        return $session;
    }

    /**
     * @param  list<int>  $unitIds
     * @return list<Unit>
     */
    private function unitsInOrder(User $user, array $unitIds): array
    {
        $units = $user->units()->active()->whereIn('id', $unitIds)->get();

        if ($units->count() !== count(array_unique($unitIds))) {
            throw ValidationException::withMessages(['unit_ids' => __('Those verses aren’t all in your library.')]);
        }

        $scopes = $units->map(fn (Unit $unit) => $unit->section_id !== null
            ? "section:{$unit->section_id}"
            : "chapter:{$unit->translation_id}:{$unit->book?->value}:{$unit->chapter}")->unique();

        if ($scopes->count() > 1) {
            throw ValidationException::withMessages(['unit_ids' => __('A session covers at most one chapter or section.')]);
        }

        return array_values($units->sortBy(fn (Unit $unit) => $unit->section_id !== null ? $unit->position : $unit->verse)->all());
    }

    /**
     * @param  list<Unit>  $units
     */
    private function strictestFor(array $units, ?Collection $collection): GradingSettings
    {
        if ($units === []) {
            throw ValidationException::withMessages(['unit_ids' => __('There’s nothing to recite.')]);
        }

        $settings = array_map(fn (Unit $unit) => $this->resolver->forUnit($unit, $collection), $units);

        return GradingSettings::strictest(...$settings);
    }
}

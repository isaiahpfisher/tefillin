<?php

namespace App\Recitation;

use App\Enums\Strictness;
use App\Grading\GradingSettings;
use App\Grading\GradingSettingsResolver;
use App\Library\MissingUnitText;
use App\Models\Collection;
use App\Models\Passage;
use App\Models\RecitationSession;
use App\Models\Unit;
use App\Models\User;
use App\Services\Esv\EsvRequestFailed;
use Illuminate\Validation\ValidationException;
use Throwable;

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
     * @param  Strictness|null  $strictness  Chosen on the practice screen for this session only.
     *
     * @throws QuotaExhausted
     * @throws EsvRequestFailed
     * @throws MissingUnitText
     */
    public function __invoke(User $user, ?int $passageId, array $unitIds, ?int $collectionId, ?Strictness $strictness = null): RecitationSession
    {
        if ($this->quota->isExhausted($user)) {
            throw new QuotaExhausted('You’ve used today’s transcription allowance. It resets at 4:00 AM.');
        }

        $collection = $collectionId === null ? null : $user->collections()->whereKey($collectionId)->first();

        if ($collectionId !== null && $collection === null) {
            throw ValidationException::withMessages(['collection_id' => __('That collection doesn’t exist.')]);
        }

        [$passage, $units] = $this->items($user, $passageId, $unitIds);

        $settings = $this->settings($passage, $units, $collection);

        if ($strictness !== null) {
            $settings = new GradingSettings($strictness, $settings->threshold);
        }

        $session = RecitationSession::create([
            'user_id' => $user->id,
            'passage_id' => $passage?->id,
            'collection_id' => $collection?->id,
            'unit_ids' => array_map(fn (Unit $unit) => $unit->id, $units),
            'strictness' => $settings->strictness,
            'threshold' => $settings->threshold,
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
     * What a session would cover. Throws if it isn't the user's to recite.
     *
     * @param  list<int>  $unitIds  Ignored when a passage is given.
     * @return array{Passage|null, non-empty-list<Unit>}
     */
    public function items(User $user, ?int $passageId, array $unitIds): array
    {
        $passage = null;

        if ($passageId !== null) {
            $passage = $user->passages()->active()->whereKey($passageId)->first()
                ?? throw ValidationException::withMessages(['passage_id' => __('That passage doesn’t exist.')]);
            $units = array_values($passage->units->all());
        } else {
            $units = $this->unitsInOrder($user, $unitIds);
        }

        if ($units === []) {
            throw ValidationException::withMessages(['unit_ids' => __('There’s nothing to recite.')]);
        }

        return [$passage, $units];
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
     * The settings a session covering these items is graded with, before any
     * override from the practice screen.
     *
     * @param  non-empty-list<Unit>  $units
     */
    public function settings(?Passage $passage, array $units, ?Collection $collection): GradingSettings
    {
        return $passage !== null
            ? $this->resolver->forPassage($passage, $collection)
            : $this->strictestFor($units, $collection);
    }

    /**
     * @param  non-empty-list<Unit>  $units
     */
    private function strictestFor(array $units, ?Collection $collection): GradingSettings
    {
        $settings = array_map(fn (Unit $unit) => $this->resolver->forUnit($unit, $collection), $units);

        return GradingSettings::strictest(...$settings);
    }
}

<?php

namespace App\Grading;

use App\Models\Collection;
use App\Models\Passage;
use App\Models\Unit;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Decides which grading settings apply to an attempt (§4.6):
 *
 * - Practicing from a collection: that collection's settings.
 * - Otherwise (e.g. the due-today queue): the strictest settings among every
 *   collection containing the item, directly, through a passage, or through
 *   its document.
 * - Items in no collection: the user's global defaults.
 */
class GradingSettingsResolver
{
    public function forUnit(Unit $unit, ?Collection $practicingFrom = null): GradingSettings
    {
        if ($practicingFrom !== null) {
            return $practicingFrom->settings();
        }

        $documentId = $unit->section?->document_id;

        return $this->strictestOf($unit->user, function (Builder $query) use ($unit, $documentId) {
            $query->whereHas('units', fn (Builder $q) => $q->whereKey($unit->id))
                ->orWhereHas('passages', fn (Builder $q) => $q->whereHas('units', fn (Builder $q) => $q->whereKey($unit->id)));

            if ($documentId !== null) {
                $query->orWhereHas('documents', fn (Builder $q) => $q->whereKey($documentId));
            }
        });
    }

    public function forPassage(Passage $passage, ?Collection $practicingFrom = null): GradingSettings
    {
        if ($practicingFrom !== null) {
            return $practicingFrom->settings();
        }

        $documentId = $passage->section?->document_id;

        return $this->strictestOf($passage->user, function (Builder $query) use ($passage, $documentId) {
            $query->whereHas('passages', fn (Builder $q) => $q->whereKey($passage->id));

            if ($documentId !== null) {
                $query->orWhereHas('documents', fn (Builder $q) => $q->whereKey($documentId));
            }
        });
    }

    /**
     * @param  Closure(Builder<Collection>): void  $containing
     */
    private function strictestOf(User $user, Closure $containing): GradingSettings
    {
        $settings = Collection::where('user_id', $user->id)
            ->where($containing)
            ->get()
            ->map(fn (Collection $collection) => $collection->settings())
            ->all();

        return $settings === []
            ? $user->gradingDefaults()
            : GradingSettings::strictest(...$settings);
    }
}

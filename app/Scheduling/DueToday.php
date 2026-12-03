<?php

namespace App\Scheduling;

use App\Models\Unit;
use App\Models\User;
use App\Recitation\RecitationPrompts;
use App\Support\PracticeDay;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Everything due on the home screen (§7.1): due verses and cards, grouped into
 * runs of adjacent ones. No lead-in verses are added, and each run stays
 * within one chapter or section (§6.1).
 */
class DueToday
{
    /**
     * @return list<array{key: string, title: string, detail: string, kind: string, count: int, query: array{units: list<int>}}>
     */
    public function for(User $user): array
    {
        return $this->runs($this->dueUnits($user, $user->today()));
    }

    /**
     * @return list<Unit> Scripture in Bible order, then custom texts in document order.
     */
    private function dueUnits(User $user, PracticeDay $today): array
    {
        $units = $user->units()
            ->active()
            ->whereHas('reviewState', fn (Builder $query) => $this->dueBy($query, $today))
            ->with(['translation', 'section.document'])
            ->get()
            ->sort(fn (Unit $a, Unit $b) => $this->sortKey($a) <=> $this->sortKey($b));

        return array_values($units->all());
    }

    /**
     * @return list<int>
     */
    private function sortKey(Unit $unit): array
    {
        return $unit->isScripture()
            ? [0, (int) $unit->translation_id, (int) $unit->book?->value, (int) $unit->chapter, (int) $unit->verse]
            : [1, (int) $unit->section?->document_id, (int) $unit->section?->position, $unit->position, 0];
    }

    /**
     * @param  list<Unit>  $units
     * @return list<array{key: string, title: string, detail: string, kind: string, count: int, query: array{units: list<int>}}>
     */
    private function runs(array $units): array
    {
        $groups = [];
        $current = [];

        foreach ($units as $unit) {
            $previous = $current[array_key_last($current) ?? -1] ?? null;

            if ($previous !== null && ! $this->follows($previous, $unit)) {
                $groups[] = $current;
                $current = [];
            }

            $current[] = $unit;
        }

        if ($current !== []) {
            $groups[] = $current;
        }

        return array_map(function (array $group) {
            $ids = array_map(fn (Unit $unit) => $unit->id, $group);

            return [
                'key' => 'units-'.implode('-', $ids),
                // Several cards go by their text's name; one, by its question.
                'title' => $group[0]->isScripture() || count($group) === 1 ? RecitationPrompts::title($group) : RecitationPrompts::source($group[0]),
                'detail' => $this->runDetail($group[0], count($group)),
                'kind' => $group[0]->isScripture() ? 'verse' : 'card',
                'count' => count($group),
                'query' => ['units' => $ids],
            ];
        }, $groups);
    }

    private function follows(Unit $previous, Unit $unit): bool
    {
        if ($unit->isScripture()) {
            return $previous->translation_id === $unit->translation_id
                && $previous->book === $unit->book
                && $previous->chapter === $unit->chapter
                && $previous->verse + 1 === $unit->verse;
        }

        return $previous->section_id === $unit->section_id
            && $previous->position + 1 === $unit->position;
    }

    private function runDetail(Unit $first, int $count): string
    {
        if ($first->isScripture()) {
            return $this->count($count, 'verse').' · '.$first->translation?->code;
        }

        return implode(' · ', array_filter([
            $count === 1 ? RecitationPrompts::source($first) : null,
            $first->section?->title,
            $count === 1 ? null : $this->count($count, 'card'),
        ]));
    }

    /**
     * @param  Builder<covariant Model>  $query
     */
    private function dueBy(Builder $query, PracticeDay $today): void
    {
        $query->where('due_on', '<=', $today->date);
    }

    private function count(int $count, string $noun): string
    {
        return $count.' '.$noun.($count === 1 ? '' : 's');
    }
}

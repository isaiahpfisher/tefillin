<?php

namespace App\Scheduling;

use App\Models\Passage;
use App\Models\ReviewState;
use App\Models\Unit;
use App\Models\User;
use App\Recitation\RecitationPrompts;
use App\Support\PracticeDay;
use Illuminate\Database\Eloquent\Builder;

/**
 * Everything due on the home screen (§7.1): due units grouped into runs of
 * adjacent verses or items, then due passages as their own items. No lead-in
 * verses are added, and each run stays within one chapter or section (§6.1).
 */
class DueToday
{
    /**
     * @return list<array{key: string, title: string, detail: string, query: array{units: list<int>}|array{passage: int}}>
     */
    public function for(User $user): array
    {
        $today = $user->today();

        return [
            ...$this->runs($this->dueUnits($user, $today)),
            ...$this->passages($user, $today),
        ];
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
     * @return list<array{key: string, title: string, detail: string, query: array{units: list<int>}}>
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
                'title' => RecitationPrompts::title($group, null),
                'detail' => $this->runDetail($group[0], count($group)),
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

        return $this->count($count, 'item').' · '.$first->section?->document?->title;
    }

    /**
     * @return list<array{key: string, title: string, detail: string, query: array{passage: int}}>
     */
    private function passages(User $user, PracticeDay $today): array
    {
        $passages = $user->passages()
            ->active()
            ->whereHas('reviewState', fn (Builder $query) => $this->dueBy($query, $today))
            ->with(['translation', 'section.document'])
            ->withCount('units')
            ->get()
            ->sortBy([['translation_id', 'asc'], ['book', 'asc'], ['chapter', 'asc'], ['start_verse', 'asc'], ['section_id', 'asc']]);

        return array_values($passages->map(fn (Passage $passage) => [
            'key' => "passage-{$passage->id}",
            'title' => "Recite all of {$passage->label()}",
            'detail' => $passage->isScripture()
                ? $this->count((int) $passage->getAttribute('units_count'), 'verse').' · '.$passage->translation?->code
                : $this->count((int) $passage->getAttribute('units_count'), 'item').' · '.$passage->section?->document?->title,
            'query' => ['passage' => $passage->id],
        ])->all());
    }

    /**
     * @param  Builder<ReviewState>  $query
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

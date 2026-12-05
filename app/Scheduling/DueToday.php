<?php

namespace App\Scheduling;

use App\Models\Attempt;
use App\Models\Unit;
use App\Models\User;
use App\Recitation\RecitationPrompts;
use App\Support\PracticeDay;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Today's plan (§7.1): the verses and cards due, then new ones to learn, each
 * grouped into runs of adjacent ones. No lead-in verses are added, and each
 * run stays within one chapter or section (§6.1).
 *
 * After time away, at most DAILY_REVIEWS come due in a day: the ones most
 * likely to have been forgotten. The rest wait for tomorrow.
 *
 * @phpstan-type Run array{key: string, title: string, detail: string, source: string, label: string, kind: string, count: int, query: array{units: list<int>}}
 */
class DueToday
{
    public const DAILY_REVIEWS = 30;

    public function __construct(private Fsrs $fsrs) {}

    /**
     * @return list<Run>
     */
    public function for(User $user): array
    {
        return $this->plan($user)['reviews'];
    }

    /**
     * @return array{reviews: list<Run>, more_reviews: int, learn: list<Run>, more_new: int, new_per_day: int}
     */
    public function plan(User $user): array
    {
        $today = $user->today();
        $due = $this->dueUnits($user, $today);
        $chosen = $this->mostAtRisk($due, $today, self::DAILY_REVIEWS);
        $new = $this->newUnits($user);
        $learn = array_slice($new, 0, $this->newLeft($user, $today));

        return [
            'reviews' => $this->runs($chosen),
            'more_reviews' => count($due) - count($chosen),
            'learn' => $this->runs($learn),
            'more_new' => count($new) - count($learn),
            'new_per_day' => $user->new_per_day,
        ];
    }

    /**
     * The next new verse or card, for "Learn one more" once today's are done.
     *
     * @return Run|null
     */
    public function nextNew(User $user): ?array
    {
        $new = $this->newUnits($user);

        return $new === [] ? null : $this->runs([$new[0]])[0];
    }

    /**
     * @return list<Unit> Scripture in Bible order, then custom texts in document order.
     */
    private function dueUnits(User $user, PracticeDay $today): array
    {
        $units = $user->units()
            ->active()
            ->whereHas('reviewState', fn (Builder $query) => $this->dueBy($query, $today))
            ->with(['translation', 'section.document', 'reviewState'])
            ->get()
            ->sort(fn (Unit $a, Unit $b) => $this->sortKey($a) <=> $this->sortKey($b));

        return array_values($units->all());
    }

    /**
     * The given number of due units least likely to be remembered, kept in
     * their reading order.
     *
     * @param  list<Unit>  $units
     * @return list<Unit>
     */
    private function mostAtRisk(array $units, PracticeDay $today, int $limit): array
    {
        if (count($units) <= $limit) {
            return $units;
        }

        $recall = [];

        foreach ($units as $index => $unit) {
            $state = $unit->reviewState;
            $elapsed = $state === null ? 0 : (int) CarbonImmutable::parse($state->last_reviewed_on, 'UTC')->diffInDays(CarbonImmutable::parse($today->date, 'UTC'));
            $recall[$index] = $state === null ? 0.0 : $this->fsrs->retrievability($state->stability, $elapsed);
        }

        asort($recall);
        $keep = array_flip(array_slice(array_keys($recall), 0, $limit));

        return array_values(array_filter($units, fn (int $index) => isset($keep[$index]), ARRAY_FILTER_USE_KEY));
    }

    /**
     * Verses and cards never recited, oldest first, then in reading order.
     *
     * @return list<Unit>
     */
    private function newUnits(User $user): array
    {
        $units = $user->units()
            ->active()
            ->whereDoesntHave('reviewState')
            ->with(['translation', 'section.document'])
            ->get()
            ->sort(fn (Unit $a, Unit $b) => [$a->created_at?->toDateString(), ...$this->sortKey($a)] <=> [$b->created_at?->toDateString(), ...$this->sortKey($b)]);

        return array_values($units->all());
    }

    /**
     * How many more new verses or cards to suggest today: the daily number,
     * less those recited for the first time today.
     */
    private function newLeft(User $user, PracticeDay $today): int
    {
        $started = Attempt::query()
            ->where('user_id', $user->id)
            ->where('practiced_on', $today->date)
            ->where('counted', true)
            ->whereNull('interval_before')
            ->distinct()
            ->count('attemptable_id');

        return max(0, $user->new_per_day - $started);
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
     * @return list<Run>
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
                // Where it's from and exactly what it is, so steps from the
                // same chapter or text can share one heading on Today.
                'source' => $this->runSource($group[0]),
                'label' => $this->runLabel($group[0], collect($group)->last() ?? $group[0], $group),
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

    /**
     * "Psalm 23 · KJV", or "Westminster Shorter Catechism · Questions 1–10".
     */
    private function runSource(Unit $first): string
    {
        if ($first->isScripture()) {
            return "{$first->book?->chapterLabel()} {$first->chapter} · {$first->translation?->code}";
        }

        return implode(' · ', array_filter([RecitationPrompts::source($first), $first->section?->title]));
    }

    /**
     * "Psalm 23:1–4", "Cards 1–4", or one card's question.
     *
     * @param  list<Unit>  $group
     */
    private function runLabel(Unit $first, Unit $last, array $group): string
    {
        if ($first->isScripture()) {
            return RecitationPrompts::title($group);
        }

        if ($first->is($last)) {
            return $first->prompt ?? "Card {$first->position}";
        }

        return "Cards {$first->position}–{$last->position}";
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

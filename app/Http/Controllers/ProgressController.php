<?php

namespace App\Http\Controllers;

use App\Models\Attempt;
use App\Models\Passage;
use App\Models\Unit;
use App\Models\User;
use App\Progress\OverallProgress;
use App\Progress\TroubleWords;
use App\Recitation\RecitationPrompts;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Progress overall, and the history of one unit or passage (§8.2).
 */
class ProgressController extends Controller
{
    private const HISTORY_ATTEMPTS = 50;

    /** How many recent attempts decide a unit's strength within a passage. */
    private const RECENT_FOR_STRENGTH = 5;

    private const WEAKEST_SHOWN = 3;

    public function index(Request $request, OverallProgress $progress): Response
    {
        return Inertia::render('progress/index', $progress->for($this->user($request)));
    }

    public function unit(Request $request, Unit $unit, TroubleWords $trouble): Response
    {
        abort_unless($unit->user_id === $this->user($request)->id, 404);

        $attempts = $unit->attempts()->latest('id')->limit(self::HISTORY_ATTEMPTS)->get();

        return Inertia::render('progress/history', [
            'kind' => 'unit',
            'label' => RecitationPrompts::forUnit($unit),
            'translation' => $unit->translation?->code,
            'is_esv' => $unit->translation?->isEsv() === true,
            'archived' => $unit->archived_at !== null,
            'next_due_on' => $unit->reviewState?->due_on,
            'recite' => ['units' => [$unit->id]],
            'attempts' => $this->attemptRows($attempts),
            'trouble_words' => $trouble->from($attempts),
            'weakest' => [],
        ]);
    }

    public function passage(Request $request, Passage $passage, TroubleWords $trouble): Response
    {
        abort_unless($passage->user_id === $this->user($request)->id, 404);

        $attempts = $passage->attempts()->latest('id')->limit(self::HISTORY_ATTEMPTS)->get();
        $units = $passage->units()->get();
        $unitAttempts = Attempt::where('attemptable_type', 'unit')
            ->whereIn('attemptable_id', $units->pluck('id'))
            ->latest('id')
            ->limit(self::HISTORY_ATTEMPTS * max(1, min($units->count(), 20)))
            ->get();

        return Inertia::render('progress/history', [
            'kind' => 'passage',
            'label' => $passage->label(),
            'translation' => $passage->translation?->code,
            'is_esv' => $passage->translation?->isEsv() === true,
            'archived' => $passage->archived_at !== null,
            'next_due_on' => $passage->reviewState?->due_on,
            'recite' => ['passage' => $passage->id],
            'attempts' => $this->attemptRows($attempts),
            'trouble_words' => $trouble->from($unitAttempts),
            'weakest' => $this->weakest($units, $unitAttempts),
        ]);
    }

    /**
     * @param  Collection<int, Attempt>  $attempts
     * @return list<array<string, mixed>>
     */
    private function attemptRows(Collection $attempts): array
    {
        return array_values($attempts->map(fn (Attempt $attempt) => [
            'id' => $attempt->id,
            'practiced_on' => CarbonImmutable::parse($attempt->practiced_on)->toDateString(),
            'accuracy' => round($attempt->accuracy, 1),
            'grade' => $attempt->grade->value,
            'errors' => $attempt->errors,
            'target_words' => $attempt->target_words,
            'strictness' => $attempt->strictness->value,
            'threshold' => $attempt->threshold,
            'transcript' => $attempt->transcript,
            'words' => $attempt->word_diffs,
            'meaning' => $attempt->meaning,
        ])->all());
    }

    /**
     * The units doing worst across their recent attempts, skipping perfect ones.
     *
     * @param  Collection<int, Unit>  $units
     * @param  Collection<int, Attempt>  $attempts
     * @return list<array{id: int, label: string, accuracy: float}>
     */
    private function weakest(Collection $units, Collection $attempts): array
    {
        $byUnit = $attempts->groupBy('attemptable_id');
        $rows = [];

        foreach ($units as $unit) {
            $recent = ($byUnit[$unit->id] ?? collect())->take(self::RECENT_FOR_STRENGTH);
            $accuracy = $recent->avg('accuracy');

            if ($accuracy !== null && $accuracy < 100) {
                $rows[] = ['id' => $unit->id, 'label' => RecitationPrompts::forUnit($unit), 'accuracy' => round((float) $accuracy, 1)];
            }
        }

        usort($rows, fn (array $a, array $b) => $a['accuracy'] <=> $b['accuracy']);

        return array_slice($rows, 0, self::WEAKEST_SHOWN);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Unit;
use App\Models\User;
use App\Progress\OverallProgress;
use App\Progress\ReviewGaps;
use App\Progress\TroubleWords;
use App\Recitation\RecitationPrompts;
use App\Recitation\RecitationResults;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Progress overall, and the history of each verse or card (§8.2).
 */
class ProgressController extends Controller
{
    private const HISTORY_ATTEMPTS = 50;

    public function index(Request $request, OverallProgress $progress): Response
    {
        $user = $this->user($request);

        return Inertia::render('progress/index', [...$progress->for($user), 'threshold' => $user->threshold]);
    }

    public function unit(Request $request, Unit $unit, TroubleWords $trouble, RecitationResults $results, ReviewGaps $gaps): Response
    {
        $user = $this->user($request);
        abort_unless($unit->user_id === $user->id, 404);

        $attempts = $unit->attempts()->with('attemptable.reviewState')->latest('id')->limit(self::HISTORY_ATTEMPTS)->get();
        $texts = $results->texts($attempts->all());

        return Inertia::render('progress/history', [
            'label' => RecitationPrompts::forUnit($unit),
            'prompt' => RecitationPrompts::question($unit),
            'translation' => $unit->translationCode(),
            'is_esv' => $unit->isEsv(),
            'next_due_on' => $unit->reviewState?->due_on,
            'unit_id' => $unit->id,
            'archived' => $unit->archived_at !== null,
            'attempts' => $attempts->map(fn ($attempt) => $results->attempt($attempt, $texts[$attempt->id] ?? null))->values(),
            'trouble_words' => $trouble->from($attempts),
            ...$gaps->for($unit, CarbonImmutable::parse($user->today()->date)),
        ]);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}

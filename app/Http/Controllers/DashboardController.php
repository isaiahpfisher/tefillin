<?php

namespace App\Http\Controllers;

use App\Models\Attempt;
use App\Models\User;
use App\Progress\OverallProgress;
use App\Recitation\UsageQuota;
use App\Scheduling\DueToday;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, DueToday $due, UsageQuota $quota, OverallProgress $progress): Response
    {
        /** @var User $user */
        $user = $request->user();
        $today = $user->today();
        $hasLibrary = $user->units()->active()->exists();
        $plan = $due->plan($user);
        $recited = Attempt::where('user_id', $user->id)->where('practiced_on', $today->date);

        return Inertia::render('dashboard', [
            'date' => CarbonImmutable::parse($today->date)->format('l, F j'),
            // Reviews first, then new verses or cards to learn (§7.1).
            'items' => $plan['reviews'],
            'learn' => $plan['learn'],
            'more_reviews' => $plan['more_reviews'],
            'more_new' => $plan['more_new'],
            'new_per_day' => $plan['new_per_day'],
            // For "Learn one more" once today's plan is done.
            'next_new' => $plan['learn'] === [] ? $due->nextNew($user) : null,
            'has_library' => $hasLibrary,
            'exhausted' => $quota->isExhausted($user),
            'stats' => [
                'streak' => $progress->streak($user, CarbonImmutable::parse($today->date)),
                'memorized' => $progress->memorized($user),
                'total' => $user->units()->active()->count(),
                'today' => (clone $recited)->count(),
                'today_average' => (clone $recited)->count() === 0 ? null : (int) round((float) (clone $recited)->avg('accuracy')),
            ],
            // For adding a first verse in one click.
            'translation_id' => $user->defaultTranslation()?->id,
        ]);
    }
}

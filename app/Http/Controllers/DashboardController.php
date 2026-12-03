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

        return Inertia::render('dashboard', [
            'date' => CarbonImmutable::parse($today->date)->format('l, F j'),
            'items' => $due->for($user),
            'has_library' => $hasLibrary,
            'exhausted' => $quota->isExhausted($user),
            'stats' => [
                'streak' => $progress->streak($user, CarbonImmutable::parse($today->date)),
                'memorized' => $progress->memorized($user),
                'total' => $user->units()->active()->count(),
                'today' => Attempt::where('user_id', $user->id)->where('practiced_on', $today->date)->count(),
            ],
            // For adding a first verse in one click.
            'translation_id' => $user->defaultTranslation()?->id,
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Recitation\UsageQuota;
use App\Scheduling\DueToday;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, DueToday $due, UsageQuota $quota): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('dashboard', [
            'date' => CarbonImmutable::parse($user->today()->date)->format('l, F j'),
            'items' => $due->for($user),
            'has_library' => $user->units()->active()->exists(),
            'exhausted' => $quota->isExhausted($user),
        ]);
    }
}

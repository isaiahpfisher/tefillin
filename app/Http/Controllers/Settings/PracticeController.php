<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PracticeSettingsRequest;
use App\Models\Translation;
use App\Recitation\UsageQuota;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PracticeController extends Controller
{
    /**
     * Show the user's practice settings page (§10).
     */
    public function edit(Request $request, UsageQuota $quota): Response
    {
        $user = $request->user();

        return Inertia::render('settings/practice', [
            'translations' => Translation::available()->orderBy('code')->get(['id', 'code', 'name']),
            'settings' => [
                'default_translation_id' => $user->defaultTranslation()?->id,
                'grading_mode' => $user->grading_mode->value,
                'threshold' => $user->threshold,
                'live_feedback' => $user->live_feedback,
                'auto_end_seconds' => $user->auto_end_seconds,
                'stall_seconds' => $user->stall_seconds,
                'new_per_day' => $user->new_per_day,
                'review_pace' => $user->review_pace->value,
            ],
            'usage' => $quota->summary($user),
        ]);
    }

    /**
     * Update the user's practice settings.
     */
    public function update(PracticeSettingsRequest $request): RedirectResponse
    {
        $request->user()->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Practice settings saved.')]);

        return to_route('practice.edit');
    }
}

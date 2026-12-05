<?php

namespace App\Http\Controllers;

use App\Learning\MemoryAids;
use App\Library\BackLink;
use App\Library\MissingUnitText;
use App\Library\UnitText;
use App\Models\Unit;
use App\Recitation\RecitationPrompts;
use App\Recitation\StartRecitation;
use App\Recitation\UsageQuota;
use App\Services\Esv\EsvRequestFailed;
use App\Services\Transcription\Transcriber;
use App\Services\Transcription\TranscriptionFailed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Learning a verse or card before it's recited (§6.6). The text is shown, as
 * on the chapter page, and nothing is graded or scheduled. There's no
 * recitation session, so the rule that a recitation never reveals its text
 * (§1.4) doesn't apply here.
 */
class LearnController extends Controller
{
    public function show(Request $request, StartRecitation $start, UnitText $unitText, MemoryAids $aids): Response
    {
        try {
            $units = $start->units($request->user(), $this->unitIds($request));
        } catch (ValidationException) {
            abort(404);
        }

        // Once per request: the aids are loaded by a second request that
        // needs the text but not the rest of the page.
        $loaded = false;
        $cached = null;
        $texts = function () use ($unitText, $units, &$loaded, &$cached): ?array {
            if (! $loaded) {
                $loaded = true;

                try {
                    $cached = $unitText->forUnits($units);
                } catch (EsvRequestFailed|MissingUnitText) {
                    $cached = null;
                }
            }

            return $cached;
        };

        return Inertia::render('learn/learn', [
            'title' => RecitationPrompts::title($units),
            'units' => fn () => array_map(fn (Unit $unit) => [
                'id' => $unit->id,
                'label' => RecitationPrompts::forUnit($unit),
                'prompt' => RecitationPrompts::question($unit),
                'text' => $texts()[$unit->id] ?? null,
            ], $units),
            'text_available' => fn () => $texts() !== null,
            'source' => RecitationPrompts::source($units[0]),
            'is_scripture' => $units[0]->isScripture(),
            'is_esv' => $units[0]->isEsv(),
            'translation' => $units[0]->translationCode(),
            'unit_ids' => array_map(fn (Unit $unit) => $unit->id, $units),
            'back' => BackLink::for($units[0]),
            'memory_aids' => Inertia::defer(fn () => ($text = $texts()) === null ? [] : $aids->for($units, $text)),
        ]);
    }

    /**
     * Where the browser streams live audio while learning (§5.9). As in a
     * recitation, a null URL means the fake transcriber, and the browser uses
     * typed text instead.
     */
    public function stream(Request $request, Transcriber $transcriber, UsageQuota $quota): JsonResponse
    {
        if ($quota->isExhausted($request->user())) {
            return response()->json(['error' => 'quota_exhausted', 'message' => 'You’ve used today’s listening time. You can still learn by reading aloud and moving on by hand.'], 403);
        }

        try {
            return response()->json(['url' => $transcriber->streamUrl()]);
        } catch (TranscriptionFailed) {
            return response()->json(['error' => 'live_unavailable', 'message' => 'Listening is paused. Move on by hand with Next round.'], 503);
        }
    }

    /**
     * @return list<int>
     */
    private function unitIds(Request $request): array
    {
        return array_values(array_map(intval(...), array_filter((array) $request->query('units', []), is_numeric(...))));
    }
}

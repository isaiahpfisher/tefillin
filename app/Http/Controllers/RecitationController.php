<?php

namespace App\Http\Controllers;

use App\Http\Requests\Recitation\RecitationAudioRequest;
use App\Http\Requests\Recitation\StartRecitationRequest;
use App\Models\RecitationSession;
use App\Models\Unit;
use App\Recitation\QuotaExhausted;
use App\Recitation\RecitationEngine;
use App\Recitation\RecitationResults;
use App\Recitation\StartRecitation;
use App\Recitation\UsageQuota;
use App\Services\Esv\EsvRequestFailed;
use App\Services\Transcription\TranscriptionFailed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;

/**
 * JSON API for the recitation screen. Until a session is finished, responses
 * must never contain the target text, apart from hinted words (§1.4).
 */
class RecitationController extends Controller
{
    public function store(StartRecitationRequest $request, StartRecitation $start, UsageQuota $quota): JsonResponse
    {
        $user = $request->user();

        /** @var list<int> $unitIds */
        $unitIds = $request->array('unit_ids');
        $passageId = $request->integer('passage_id') ?: null;
        $collectionId = $request->integer('collection_id') ?: null;

        try {
            $session = $start($user, $passageId, $unitIds, $collectionId);
        } catch (QuotaExhausted $e) {
            return response()->json(['error' => 'quota_exhausted', 'message' => $e->getMessage(), 'usage' => $quota->summary($user)], 403);
        } catch (EsvRequestFailed) {
            return $this->unavailable('esv_unavailable', 'The ESV text couldn’t be loaded. Please try again.');
        }

        $units = $session->units();

        return response()->json([
            'id' => $session->id,
            'title' => $session->passage?->label() ?? $units[0]->promptText(),
            'prompts' => array_map(fn (Unit $unit) => ['unit_id' => $unit->id, 'prompt' => $unit->promptText()], $units),
            'is_esv' => $units[0]->translation?->isEsv() === true,
            'strictness' => $session->strictness->value,
            'threshold' => $session->threshold,
        ], 201);
    }

    public function hint(RecitationAudioRequest $request, RecitationSession $session, RecitationEngine $engine): JsonResponse
    {
        if ($session->isCompleted()) {
            return $this->alreadyFinished();
        }

        try {
            return response()->json($engine->hint($session, $this->audio($request)));
        } catch (EsvRequestFailed) {
            return $this->unavailable('esv_unavailable', 'The hint couldn’t be loaded.');
        }
    }

    public function live(RecitationAudioRequest $request, RecitationSession $session, RecitationEngine $engine): JsonResponse
    {
        if ($session->isCompleted()) {
            return $this->alreadyFinished();
        }

        $audio = $this->audio($request);
        abort_if($audio === null, 422);

        try {
            return response()->json($engine->live($session, $audio));
        } catch (TranscriptionFailed|EsvRequestFailed) {
            // The browser keeps recording and pauses the live display (§5.9).
            return $this->unavailable('live_unavailable', 'Live feedback is paused.');
        }
    }

    public function finish(RecitationAudioRequest $request, RecitationSession $session, RecitationEngine $engine, RecitationResults $results): JsonResponse
    {
        $audio = $this->audio($request);
        abort_if($audio === null, 422);

        try {
            $finished = $engine->finish($session, $audio);
        } catch (TranscriptionFailed|EsvRequestFailed) {
            // Never graded; the browser still has the recording to resubmit (§5.9).
            return $this->unavailable('transcription_failed', 'We couldn’t process your recitation. Your recording is safe, so please try again.');
        }

        return response()->json($results->for($finished, $request->user()));
    }

    private function audio(RecitationAudioRequest $request): ?UploadedFile
    {
        $audio = $request->file('audio');

        return $audio instanceof UploadedFile ? $audio : null;
    }

    private function alreadyFinished(): JsonResponse
    {
        return response()->json(['error' => 'already_finished', 'message' => 'This recitation has finished.'], 409);
    }

    private function unavailable(string $error, string $message): JsonResponse
    {
        return response()->json(['error' => $error, 'message' => $message], 503);
    }
}

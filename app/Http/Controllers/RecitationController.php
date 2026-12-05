<?php

namespace App\Http\Controllers;

use App\Grading\Judge\JudgingFailed;
use App\Http\Requests\Recitation\LiveTranscriptRequest;
use App\Http\Requests\Recitation\RecitationAudioRequest;
use App\Http\Requests\Recitation\StartRecitationRequest;
use App\Library\BackLink;
use App\Library\MissingUnitText;
use App\Models\RecitationSession;
use App\Models\Unit;
use App\Recitation\AnswersMissing;
use App\Recitation\QuotaExhausted;
use App\Recitation\RecitationEngine;
use App\Recitation\RecitationPrompts;
use App\Recitation\RecitationResults;
use App\Recitation\StartRecitation;
use App\Recitation\UsageQuota;
use App\Scheduling\DueToday;
use App\Services\Esv\EsvRequestFailed;
use App\Services\Transcription\FakeTranscriber;
use App\Services\Transcription\Transcriber;
use App\Services\Transcription\TranscriptionFailed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * JSON API for the recitation screen. Until a session is finished, responses
 * must never contain the target text, apart from hinted words (§1.4).
 */
class RecitationController extends Controller
{
    /**
     * The screen before recording starts. No session exists until Start is
     * pressed, so opening this page uses nothing and fetches no ESV text.
     */
    public function create(Request $request, StartRecitation $start, UsageQuota $quota): Response|JsonResponse
    {
        $user = $request->user();

        try {
            $units = $start->units($user, $this->unitIds($request));
        } catch (ValidationException) {
            abort(404);
        }

        return $this->page($request, 'recitations/recite', [
            'title' => RecitationPrompts::title($units),
            // Cards with prompts are answered one at a time. Anything else,
            // such as verses or a creed, is recited straight through.
            'cards' => RecitationPrompts::cards($units),
            'source' => RecitationPrompts::source($units[0]),
            'count' => count($units),
            'is_scripture' => $units[0]->isScripture(),
            'unit_ids' => array_map(fn (Unit $unit) => $unit->id, $units),
            'back' => BackLink::for($units[0]),
            'is_esv' => $units[0]->isEsv(),
            'translation' => $units[0]->translationCode(),
            'threshold' => $user->threshold,
            'grading' => $user->grading_mode->label(),
            'usage' => $quota->summary($user),
            'preferences' => [
                'live_feedback' => $user->live_feedback,
                'auto_end_seconds' => $user->auto_end_seconds,
                'stall_seconds' => $user->stall_seconds,
            ],
            // Today's items start with one click (§7.1).
            'autostart' => $request->boolean('start') && ! $quota->isExhausted($user),
        ]);
    }

    public function show(Request $request, RecitationSession $session, RecitationResults $results, DueToday $due, UsageQuota $quota): Response
    {
        abort_unless($session->isCompleted(), 404);

        $user = $request->user();
        $plan = $due->plan($user);
        $units = $session->units();
        // Today's plan goes on from here: reviews first, then learning (§7.1).
        $next = $plan['reviews'][0] ?? (isset($plan['learn'][0]) ? [...$plan['learn'][0], 'kind' => 'learn'] : null);

        return Inertia::render('recitations/results', [
            ...$results->for($session, $user),
            'next' => $quota->isExhausted($user) ? null : $next,
            'remaining' => count($plan['reviews']) + count($plan['learn']),
            'again' => ['units' => $session->unit_ids],
            'back' => BackLink::for($units[0]),
        ]);
    }

    public function store(StartRecitationRequest $request, StartRecitation $start, UsageQuota $quota): JsonResponse
    {
        $user = $request->user();

        try {
            $session = $start($user, $this->unitIds($request));
        } catch (QuotaExhausted $e) {
            return response()->json(['error' => 'quota_exhausted', 'message' => $e->getMessage(), 'usage' => $quota->summary($user)], 403);
        } catch (EsvRequestFailed) {
            return $this->unavailable('esv_unavailable', 'The ESV text couldn’t be loaded. Please try again.');
        } catch (MissingUnitText $e) {
            return response()->json(['error' => 'text_missing', 'message' => "This can’t be recited. {$e->getMessage()}"], 422);
        }

        return response()->json([
            'id' => $session->id,
            'threshold' => $session->threshold,
        ], 201);
    }

    public function hint(RecitationAudioRequest $request, RecitationSession $session, RecitationEngine $engine, Transcriber $transcriber): JsonResponse
    {
        if ($session->isCompleted()) {
            return $this->alreadyFinished();
        }

        $this->useFakeTranscript($request, $transcriber);

        try {
            return response()->json($engine->hint($session, $this->audio($request), $this->card($request, $session)));
        } catch (EsvRequestFailed|MissingUnitText) {
            return $this->unavailable('esv_unavailable', 'The hint couldn’t be loaded.');
        }
    }

    /**
     * Where the browser streams live audio (§5.9). A null URL means the fake
     * transcriber is in use, and the browser sends its typed transcript instead.
     */
    public function stream(RecitationSession $session, Transcriber $transcriber): JsonResponse
    {
        if ($session->isCompleted()) {
            return $this->alreadyFinished();
        }

        try {
            return response()->json(['url' => $transcriber->streamUrl()]);
        } catch (TranscriptionFailed) {
            return $this->unavailable('live_unavailable', 'Live feedback is paused.');
        }
    }

    public function live(LiveTranscriptRequest $request, RecitationSession $session, RecitationEngine $engine): JsonResponse
    {
        if ($session->isCompleted()) {
            return $this->alreadyFinished();
        }

        try {
            return response()->json($engine->live($session, $request->string('transcript')->toString(), $this->card($request, $session)));
        } catch (EsvRequestFailed|MissingUnitText) {
            // The browser keeps recording and pauses the live display (§5.9).
            return $this->unavailable('live_unavailable', 'Live feedback is paused.');
        }
    }

    /**
     * One card's answer. They're sent as the user goes, so the results are
     * ready soon after the last one.
     */
    public function answer(RecitationAudioRequest $request, RecitationSession $session, int $card, RecitationEngine $engine, Transcriber $transcriber): JsonResponse
    {
        abort_unless($card < count($session->unit_ids), 404);

        // Sent again after finishing, it's a retry that has nothing left to do.
        if ($session->isCompleted()) {
            return response()->json(['saved' => true]);
        }

        $audio = $request->boolean('skipped') ? null : $this->audio($request);

        if ($audio !== null) {
            $this->useFakeTranscript($request, $transcriber);
        }

        try {
            $engine->answer($session, $card, $audio);
        } catch (TranscriptionFailed|EsvRequestFailed|MissingUnitText) {
            return $this->unavailable('transcription_failed', 'We couldn’t process one of your answers. Your recordings are safe, so please try again.');
        }

        return response()->json(['saved' => true]);
    }

    public function finish(RecitationAudioRequest $request, RecitationSession $session, RecitationEngine $engine, RecitationResults $results, Transcriber $transcriber): JsonResponse
    {
        $audio = $this->audio($request);

        $this->useFakeTranscript($request, $transcriber);

        try {
            $finished = $audio !== null
                ? $engine->finish($session, $audio)
                : $engine->finishAnswers($session, $request->integer('answered'));
        } catch (AnswersMissing) {
            return response()->json(['error' => 'answers_missing', 'message' => 'Some of your answers didn’t arrive, so nothing has been graded.'], 409);
        } catch (JudgingFailed $e) {
            // What was said is kept, so trying again only grades it (§5.9).
            report($e);

            return $this->unavailable('grading_failed', 'Your recitation was heard, but it couldn’t be graded just now. Please try again in a moment.');
        } catch (TranscriptionFailed|EsvRequestFailed|MissingUnitText) {
            // Never graded; the browser still has the recording to resubmit (§5.9).
            return $this->unavailable('transcription_failed', 'We couldn’t process your recitation. Your recording is safe, so please try again.');
        }

        return response()->json($results->for($finished, $request->user()));
    }

    /**
     * Without a Whisper key, lets development pretend what was said. The fake
     * refuses to run in production, so this does nothing for a real transcriber.
     */
    private function useFakeTranscript(RecitationAudioRequest $request, Transcriber $transcriber): void
    {
        if ($transcriber instanceof FakeTranscriber && $request->filled('fake_transcript')) {
            $transcriber->push($request->string('fake_transcript')->toString());
        }
    }

    /**
     * The card being answered, or null if they're all recited together.
     */
    private function card(Request $request, RecitationSession $session): ?int
    {
        if (! $request->filled('card')) {
            return null;
        }

        $card = $request->integer('card');
        abort_unless($card < count($session->unit_ids), 422);

        return $card;
    }

    /**
     * @return list<int>
     */
    private function unitIds(Request $request): array
    {
        $ids = $request->input('unit_ids', $request->query('units', []));

        return array_values(array_map(intval(...), array_filter((array) $ids, is_numeric(...))));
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

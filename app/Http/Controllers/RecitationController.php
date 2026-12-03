<?php

namespace App\Http\Controllers;

use App\Bible\VerseRange;
use App\Grading\Judge\JudgingFailed;
use App\Http\Requests\Recitation\LiveTranscriptRequest;
use App\Http\Requests\Recitation\RecitationAudioRequest;
use App\Http\Requests\Recitation\StartRecitationRequest;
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
    public function create(Request $request, StartRecitation $start, UsageQuota $quota): Response
    {
        $user = $request->user();

        try {
            $units = $start->units($user, $this->unitIds($request));
        } catch (ValidationException) {
            abort(404);
        }

        return Inertia::render('recitations/recite', [
            'title' => RecitationPrompts::title($units),
            // Cards with prompts are answered one at a time. Anything else,
            // such as verses or a creed, is recited straight through.
            'cards' => RecitationPrompts::cards($units),
            'source' => RecitationPrompts::source($units[0]),
            'count' => count($units),
            'is_scripture' => $units[0]->isScripture(),
            'unit_ids' => array_map(fn (Unit $unit) => $unit->id, $units),
            'back' => $this->back($units[0]),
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
        $remaining = $due->for($user);
        $units = $session->units();

        return Inertia::render('recitations/results', [
            ...$results->for($session, $user),
            'next' => $quota->isExhausted($user) ? null : ($remaining[0] ?? null),
            'remaining' => count($remaining),
            'again' => ['units' => $session->unit_ids],
            'back' => $this->back($units[0]),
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

    /**
     * Where the recitation came from in the library, to go back to.
     *
     * @return array{label: string, url: string}
     */
    private function back(Unit $unit): array
    {
        if ($unit->isScripture() && $unit->book !== null && $unit->translation !== null) {
            return [
                'label' => VerseRange::labelVerses($unit->book, (int) $unit->chapter, Unit::active()->where([
                    'user_id' => $unit->user_id,
                    'translation_id' => $unit->translation_id,
                    'book' => $unit->book->value,
                    'chapter' => $unit->chapter,
                ])->pluck('verse')->map(intval(...))),
                'url' => route('library.chapter', ['translation' => $unit->translation->code, 'bookNumber' => $unit->book->value, 'chapter' => $unit->chapter]),
            ];
        }

        $document = $unit->section?->document;

        return $document === null
            ? ['label' => 'Library', 'url' => route('library.index')]
            : ['label' => $document->title, 'url' => route('documents.show', $document)];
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

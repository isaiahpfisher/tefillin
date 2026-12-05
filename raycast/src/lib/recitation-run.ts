// The web app's RecitationRun (resources/js/lib/recitation-run.ts) for
// Raycast: the microphone comes from the Swift recorder, and audio goes up as
// WAV. The server is the same, so the rules are too (§5.9, §6.4).

import { isTemporary, messageFrom, request, type Reply } from "./api";
import { LiveStream } from "./live-stream";
import { Recorder, wav } from "./recorder";
import type { Preferences, Results } from "./types";

const LIVE_GAP_MS = 250;
const TICK_MS = 250;
const FINISH_ATTEMPTS = 3;
const SILENCE_RMS = 0.01;

// Hints asked for close together don't need the audio sent again.
const HINT_AUDIO_GAP_MS = 5000;

// A new card can appear by itself just as the user goes to the next one. This
// keeps that from skipping a card they haven't seen.
const NEW_CARD_MS = 1000;

export type RecitationState = {
    phase:
        | "ready"
        | "starting"
        | "listening"
        // The microphone stopped before the user did.
        | "interrupted"
        | "submitting"
        | "failed"
        | "finished";
    /** The card being answered, when they're answered one at a time. */
    card: number;
    /** What live transcription has heard so far, for this card. */
    heard: string;
    /** How far through the text, 0–1, as followed live. Never the text itself. */
    progress: number;
    /** How loud the microphone is, 0–1. */
    level: number;
    hints: string[];
    hinting: boolean;
    canRetry: boolean;
    elapsedSeconds: number;
    /** Live words aren't arriving, or the server can't follow them. */
    livePaused: boolean;
    /** With the fake transcriber, there are no live words at all. */
    liveUnavailable: boolean;
    stalled: boolean;
    exhausted: boolean;
    device: string | null;
    results: Results | null;
    error: string | null;
};

export const initialRecitationState: RecitationState = {
    phase: "ready",
    card: 0,
    heard: "",
    progress: 0,
    level: 0,
    hints: [],
    hinting: false,
    canRetry: false,
    elapsedSeconds: 0,
    livePaused: false,
    liveUnavailable: false,
    stalled: false,
    exhausted: false,
    device: null,
    results: null,
    error: null,
};

type Options = {
    unitIds: number[];
    /** How many cards to answer one at a time, or 0 to recite straight through. */
    cards: number;
    preferences: Preferences;
    onChange: (state: RecitationState) => void;
};

/** What was said for one card. It's sent while the next is being answered. */
type Answer = {
    card: number;
    audio: Buffer | null;
    sending: Promise<Reply> | null;
    saved: boolean;
};

export class RecitationRun {
    private state = initialRecitationState;

    private disposed = false;

    private sessionId: string | null = null;

    private recorder: Recorder | null = null;

    /** This card's audio, or all of it when reciting straight through. */
    private frames: Buffer[] = [];

    private recording: Buffer | null = null;

    private answers: Answer[] = [];

    private cardShownAt = 0;

    private timer: ReturnType<typeof setInterval> | undefined;

    private startedAt = 0;

    private lastSoundAt = 0;

    private lastRms = 0;

    private reachedEnd = false;

    private liveStream: LiveStream | null = null;

    private liveBusy = false;

    private liveTimer: ReturnType<typeof setTimeout> | undefined;

    private lastLiveAt = 0;

    private heard = "";

    private judged = "";

    private streamPaused = false;

    private judgingFailed = false;

    /** Whether live text is arriving, so the server knows the user's place. */
    private liveReady = false;

    private lastHintAudioAt = -Infinity;

    constructor(private options: Options) {}

    async start(): Promise<void> {
        if (this.state.phase !== "ready") {
            return;
        }

        this.update({ phase: "starting", error: null });

        this.recorder = new Recorder({
            onFrame: (pcm, rms) => this.onFrame(pcm, rms),
            onLost: (message) => this.microphoneLost(message),
        });

        let device: string;

        try {
            device = await this.recorder.start();
        } catch (error) {
            this.recorder = null;
            this.update({ phase: "ready", error: error instanceof Error ? error.message : String(error) });

            return;
        }

        if (this.disposed) {
            this.release();

            return;
        }

        const reply = await request("POST", "recitations", { json: { unit_ids: this.options.unitIds } });

        if (this.disposed) {
            this.release();

            return;
        }

        if (!reply.ok) {
            this.release();
            this.update({
                phase: "ready",
                exhausted: reply.data.error === "quota_exhausted",
                error: messageFrom(
                    reply,
                    isTemporary(reply)
                        ? "The recitation couldn’t start. Check your connection and try again."
                        : "This can’t be recited. It may have been changed or removed from your library.",
                ),
            });

            return;
        }

        this.sessionId = reply.data.id as string;
        // Anything heard before the session started belongs to no one.
        this.frames = [];
        this.startedAt = Date.now();
        this.lastSoundAt = this.startedAt;
        this.cardShownAt = this.startedAt;
        this.timer = setInterval(() => this.tick(), TICK_MS);

        this.update({ phase: "listening", device });

        // Auto-end relies on following along live, so with live feedback off the
        // user ends the recitation themselves.
        if (this.options.preferences.live_feedback) {
            void this.startLive();
        }
    }

    /** Go to the next card, or end the recitation if there isn't one. */
    next(): void {
        if (this.options.cards === 0) {
            void this.end();
        } else if (this.canLeaveCard()) {
            this.keepAnswer(this.takeRecording());
            this.leaveCard();
        }
    }

    /** The user doesn't know this card. It counts as missed. */
    skipCard(): void {
        if (this.canLeaveCard()) {
            this.frames = [];
            this.keepAnswer(null);
            this.leaveCard();
        }
    }

    /** Grade the cards answered so far, and leave the rest alone. */
    stopEarly(): void {
        if (this.state.phase === "listening" && this.answers.length > 0) {
            this.frames = [];
            this.finishCards();
        }
    }

    /** Grade what was recorded before the microphone stopped. */
    submitInterrupted(): void {
        if (this.state.phase !== "interrupted") {
            return;
        }

        if (this.options.cards > 0 && this.recording) {
            this.keepAnswer(this.recording);
        }

        void this.submit();
    }

    get answered(): number {
        return this.answers.length;
    }

    async hint(): Promise<void> {
        // Each hint costs a word, so a second press while one loads is ignored.
        if (this.state.phase !== "listening" || this.state.hinting || !this.sessionId) {
            return;
        }

        const { card } = this.state;

        this.update({ hinting: true });

        // Unless live feedback is working, the server hasn't heard how far the
        // user got.
        const now = Date.now();
        const sendAudio =
            !(this.liveReady && !this.state.livePaused) &&
            this.frames.length > 0 &&
            now - this.lastHintAudioAt > HINT_AUDIO_GAP_MS;

        const fields: Record<string, string> = this.options.cards > 0 ? { card: String(card) } : {};
        const reply = await request("POST", `recitations/${this.sessionId}/hint`, {
            fields,
            files: sendAudio ? [audioFile(wav(this.frames))] : [],
        });

        if (sendAudio && reply.ok) {
            this.lastHintAudioAt = now;
        }

        this.update({ hinting: false });

        // It was for a card that's since been answered.
        if (this.state.phase !== "listening" || card !== this.state.card) {
            return;
        }

        if (!reply.ok) {
            this.update({ error: messageFrom(reply, "The hint couldn’t be loaded.") });

            return;
        }

        this.update({
            error: null,
            hints: typeof reply.data.word === "string" ? [...this.state.hints, reply.data.word] : this.state.hints,
        });
    }

    keepGoing(): void {
        this.lastSoundAt = Date.now();
        this.update({ stalled: false });
    }

    /** Resubmit the recording that's still in memory, without reciting again. */
    retry(): void {
        if (this.state.phase === "failed" && this.state.canRetry) {
            void this.submit();
        }
    }

    /** Leaving discards an unfinished attempt, ungraded (§5.9). */
    dispose(): void {
        this.disposed = true;
        this.clearTimers();
        this.stopLive();
        this.recorder?.kill();
        this.recorder = null;
    }

    private onFrame(pcm: Buffer, rms: number): void {
        if (this.state.phase !== "listening") {
            return;
        }

        this.frames.push(pcm);
        this.liveStream?.send(pcm);
        this.lastRms = rms;

        if (rms > SILENCE_RMS) {
            this.lastSoundAt = Date.now();
        }
    }

    private async end(): Promise<void> {
        if (this.state.phase !== "listening") {
            return;
        }

        this.update({ phase: "submitting", stalled: false, error: null });
        this.clearTimers();
        this.stopLive();
        await this.recorder?.stop();
        this.recorder = null;
        this.recording = wav(this.frames);
        void this.submit();
    }

    private canLeaveCard(): boolean {
        return this.state.phase === "listening" && Date.now() - this.cardShownAt >= NEW_CARD_MS;
    }

    private takeRecording(): Buffer {
        const recording = wav(this.frames);
        this.frames = [];

        return recording;
    }

    private keepAnswer(audio: Buffer | null): void {
        const answer: Answer = { card: this.state.card, audio, sending: null, saved: false };

        this.answers.push(answer);

        // If this fails, it's tried again at the end.
        void this.sendAnswer(answer);
    }

    private sendAnswer(answer: Answer): Promise<Reply> {
        answer.sending ??= (async () => {
            const reply = await request("POST", `recitations/${this.sessionId ?? ""}/answers/${answer.card}`, {
                fields: answer.audio ? {} : { skipped: "1" },
                files: answer.audio ? [audioFile(answer.audio)] : [],
            });

            answer.saved = reply.ok;
            answer.sending = null;

            return reply;
        })();

        return answer.sending;
    }

    private leaveCard(): void {
        const card = this.state.card + 1;

        if (card >= this.options.cards) {
            this.finishCards();

            return;
        }

        clearTimeout(this.liveTimer);
        this.liveTimer = undefined;
        this.heard = "";
        this.judged = "";
        this.reachedEnd = false;
        // The fake transcriber has no stream to reconnect.
        this.liveReady = this.liveReady && this.liveStream === null;
        this.liveStream?.restart();
        this.lastHintAudioAt = -Infinity;
        this.lastSoundAt = Date.now();
        this.cardShownAt = this.lastSoundAt;
        this.update({ card, heard: "", progress: 0, hints: [], stalled: false, error: null });
    }

    private finishCards(): void {
        this.clearTimers();
        this.stopLive();
        this.update({ phase: "submitting", stalled: false, error: null });
        // Turn the microphone off once the last answer is in, not once everything
        // has been graded.
        void this.recorder?.stop();
        this.recorder = null;
        void this.submit();
    }

    /**
     * Stopping because the microphone was lost isn't the user's mistake, so
     * nothing is graded unless they ask (§5.9).
     */
    private microphoneLost(message: string): void {
        if (this.state.phase !== "listening") {
            return;
        }

        this.clearTimers();
        this.stopLive();
        this.recorder = null;
        this.recording = wav(this.frames);
        this.update({ phase: "interrupted", stalled: false, error: message });
    }

    /**
     * Stream the microphone and follow along as words are heard (§5.9, §6.3).
     * With the fake transcriber there's no stream, so nothing live is shown.
     */
    private async startLive(): Promise<void> {
        const first = await this.requestStream();

        if (this.state.phase !== "listening" || this.disposed) {
            return;
        }

        if (first !== null && first.url === null) {
            this.update({ liveUnavailable: true });

            return;
        }

        this.liveStream = new LiveStream({
            renew: async () => (await this.requestStream())?.url ?? null,
            onTranscript: (text) => this.hear(text),
            onPaused: (paused) => {
                this.streamPaused = paused;
                this.liveReady = this.liveReady || !paused;
                this.updateLivePaused();
            },
        });
        this.liveStream.start(first?.url ?? null);
    }

    /** A single-use stream URL; null if the server couldn't provide one. */
    private async requestStream(): Promise<{ url: string | null } | null> {
        if (!this.sessionId) {
            return null;
        }

        const reply = await request("POST", `recitations/${this.sessionId}/stream`);

        return reply.ok ? { url: typeof reply.data.url === "string" ? reply.data.url : null } : null;
    }

    private stopLive(): void {
        this.liveStream?.stop();
        this.liveStream = null;
        clearTimeout(this.liveTimer);
        this.liveTimer = undefined;
    }

    /**
     * Words arrive faster than they need following, so keep one request in
     * flight, space them out, and always send the latest text.
     */
    private hear(text: string): void {
        if (text !== this.heard) {
            this.lastSoundAt = Date.now();
            this.update({ heard: text });
        }

        this.heard = text;

        if (this.liveBusy || this.liveTimer !== undefined || text === this.judged) {
            return;
        }

        const wait = this.lastLiveAt + LIVE_GAP_MS - Date.now();

        if (wait > 0) {
            this.liveTimer = setTimeout(() => {
                this.liveTimer = undefined;
                this.hear(this.heard);
            }, wait);

            return;
        }

        void this.sendLive(text);
    }

    private tick(): void {
        const now = Date.now();
        // Speech sits around 0.01–0.2, so stretch that across the meter.
        const level = Math.round(Math.min(1, Math.sqrt(this.lastRms / 0.2)) * 10) / 10;
        const silence = now - this.lastSoundAt;
        const { auto_end_seconds, stall_seconds } = this.options.preferences;

        if (this.reachedEnd && silence >= auto_end_seconds * 1000) {
            this.next();

            return;
        }

        const elapsedSeconds = Math.floor((now - this.startedAt) / 1000);
        const stalled = silence >= stall_seconds * 1000;

        if (
            elapsedSeconds !== this.state.elapsedSeconds ||
            stalled !== this.state.stalled ||
            level !== this.state.level
        ) {
            this.update({ elapsedSeconds, stalled, level });
        }
    }

    /** Live results never affect the grade, so a failure only pauses the display. */
    private async sendLive(text: string): Promise<void> {
        if (!this.sessionId) {
            return;
        }

        const { card } = this.state;

        this.liveBusy = true;
        this.judged = text;
        this.lastLiveAt = Date.now();

        const reply = await request("POST", `recitations/${this.sessionId}/live`, {
            json: { transcript: text, ...(this.options.cards > 0 ? { card } : {}) },
        });

        this.liveBusy = false;

        if (this.state.phase !== "listening") {
            return;
        }

        // It was for a card that's since been answered.
        if (card !== this.state.card) {
            this.hear(this.heard);

            return;
        }

        this.judgingFailed = !reply.ok;

        if (reply.ok) {
            this.reachedEnd = reply.data.reached_end === true;
            this.update({ progress: Math.max(this.state.progress, Number(reply.data.progress) || 0) });
        } else {
            // Try the same text again, after a pause, so auto-end isn't missed.
            this.judged = "";
            this.lastLiveAt = Date.now() + 1000;
        }

        this.updateLivePaused();
        this.hear(this.heard);
    }

    private updateLivePaused(): void {
        const livePaused = this.streamPaused || this.judgingFailed;

        if (livePaused !== this.state.livePaused) {
            this.update({ livePaused });
        }
    }

    /**
     * A failed transcription is never scored, so retry, then let the user try
     * again rather than losing what they recited (§5.9).
     */
    private async submit(): Promise<void> {
        this.update({ phase: "submitting", error: null });

        const reply = await this.sendForGrading();

        if (this.disposed) {
            return;
        }

        if (reply.ok) {
            this.update({ phase: "finished", results: reply.data as unknown as Results });

            return;
        }

        this.update({
            phase: "failed",
            canRetry: isTemporary(reply) || [401, 429].includes(reply.status),
            error: messageFrom(
                reply,
                isTemporary(reply)
                    ? "We couldn’t process your recitation. Your recording is safe, so please try again."
                    : "This recording can’t be graded. Nothing was counted, so you can start over.",
            ),
        });
    }

    private async sendForGrading(): Promise<Reply> {
        const path = `recitations/${this.sessionId ?? ""}/finish`;

        if (this.options.cards === 0) {
            const { recording } = this;

            return this.withRetries(() => request("POST", path, { files: recording ? [audioFile(recording)] : [] }));
        }

        for (const answer of this.answers) {
            // It may still be on its way from earlier.
            await answer.sending;

            const reply = answer.saved ? null : await this.withRetries(() => this.sendAnswer(answer));

            if (reply && !reply.ok) {
                return reply;
            }
        }

        return this.withRetries(() => request("POST", path, { json: { answered: this.answers.length } }));
    }

    private async withRetries(send: () => Promise<Reply>): Promise<Reply> {
        let reply = await send();

        // Only a server or connection failure can succeed straight away. Grading
        // has already been retried by then, so the user decides.
        for (
            let attempt = 1;
            attempt < FINISH_ATTEMPTS && isTemporary(reply) && reply.data.error !== "grading_failed" && !this.disposed;
            attempt++
        ) {
            await new Promise((resolve) => setTimeout(resolve, 1000 * attempt));
            reply = await send();
        }

        return reply;
    }

    private clearTimers(): void {
        clearInterval(this.timer);
        this.timer = undefined;
    }

    private release(): void {
        this.recorder?.kill();
        this.recorder = null;
    }

    private update(changes: Partial<RecitationState>): void {
        this.state = { ...this.state, ...changes };

        if (!this.disposed) {
            this.options.onChange(this.state);
        }
    }
}

function audioFile(data: Buffer) {
    return { name: "audio", filename: "recitation.wav", type: "audio/wav", data };
}

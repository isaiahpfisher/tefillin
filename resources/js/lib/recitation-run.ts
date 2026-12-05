import RecitationController from '@/actions/App/Http/Controllers/RecitationController';
import { LiveStream } from '@/lib/live-stream';

const LIVE_GAP_MS = 250;
const FAKE_LIVE_MS = 1000;
const TICK_MS = 250;
const CHUNK_MS = 1000;
const FINISH_ATTEMPTS = 3;
const SILENCE_RMS = 0.01;

// Hints asked for close together don't need the audio sent again.
const HINT_AUDIO_GAP_MS = 5000;

// A new card can appear by itself just as the user goes to the next one. This
// keeps that from skipping a card they haven't seen.
const NEW_CARD_MS = 1000;

// Browsers differ, so use the first one this browser can record.
const AUDIO_TYPES = [
    { mime: 'audio/webm;codecs=opus', extension: 'webm' },
    { mime: 'audio/mp4', extension: 'mp4' },
    { mime: 'audio/ogg;codecs=opus', extension: 'ogg' },
];

export type RecitationTarget = { unit_ids: number[] };

export type RecitationState = {
    phase:
        | 'ready'
        | 'starting'
        | 'listening'
        // The microphone stopped before the user did.
        | 'interrupted'
        | 'submitting'
        | 'failed';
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
    /** After a failure, whether sending the same recording again could work. */
    canRetry: boolean;
    elapsedSeconds: number;
    livePaused: boolean;
    stalled: boolean;
    exhausted: boolean;
    settings: { threshold: number } | null;
    error: string | null;
};

export const initialRecitationState: RecitationState = {
    phase: 'ready',
    card: 0,
    heard: '',
    progress: 0,
    level: 0,
    hints: [],
    hinting: false,
    canRetry: false,
    elapsedSeconds: 0,
    livePaused: false,
    stalled: false,
    exhausted: false,
    settings: null,
    error: null,
};

export type RecitationPreferences = {
    live_feedback: boolean;
    auto_end_seconds: number;
    stall_seconds: number;
};

type Options = {
    target: RecitationTarget;
    /** How many cards to answer one at a time, or 0 to recite straight through. */
    cards: number;
    preferences: RecitationPreferences;
    onChange: (state: RecitationState) => void;
    onFinished: (sessionId: string) => void;
    fakeTranscript: () => string;
    clearFakeTranscript: () => void;
};

/** What was said for one card. It's sent while the next is being answered. */
type Answer = {
    card: number;
    form: Promise<FormData>;
    sending: Promise<Reply> | null;
    saved: boolean;
};

type Reply = { ok: boolean; status: number; data: Record<string, unknown> };

/**
 * One recording from Start to results (§5.9, §6.4). It's kept outside React
 * because it runs on timers and holds the microphone and the audio so far.
 */
export class RecitationRun {
    private state = initialRecitationState;

    private disposed = false;

    private sessionId: string | null = null;

    private stream: MediaStream | null = null;

    private recorder: MediaRecorder | null = null;

    private audioContext: AudioContext | null = null;

    /** What live feedback listens to. */
    private liveInput: { context: AudioContext; source: AudioNode } | null =
        null;

    private chunks: Blob[] = [];

    private recording: Blob | null = null;

    private answers: Answer[] = [];

    private cardShownAt = 0;

    private extension = 'webm';

    private timers: number[] = [];

    private startedAt = 0;

    private lastSoundAt = 0;

    private reachedEnd = false;

    private liveStream: LiveStream | null = null;

    private liveBusy = false;

    private liveTimer: number | undefined;

    private lastLiveAt = 0;

    /** The latest transcript heard, and the last one sent for judging. */
    private heard = '';

    private judged = '';

    private streamPaused = false;

    private judgingFailed = false;

    /** Whether live text is arriving, so the server knows the user's place. */
    private liveReady = false;

    private lastHintAudioAt = -Infinity;

    private wakeLock: WakeLockSentinel | null = null;

    constructor(private options: Options) {}

    async start(): Promise<void> {
        if (this.state.phase !== 'ready') {
            return;
        }

        if (
            !navigator.mediaDevices?.getUserMedia ||
            typeof MediaRecorder === 'undefined'
        ) {
            this.update({
                error: window.isSecureContext
                    ? 'This browser can’t record audio. Try a current version of Chrome, Firefox, Edge, or Safari.'
                    : 'Recording needs a secure (HTTPS) connection.',
            });

            return;
        }

        this.update({ phase: 'starting', error: null });

        try {
            this.stream = await navigator.mediaDevices.getUserMedia({
                audio: true,
            });
        } catch (error) {
            this.update({ phase: 'ready', error: microphoneError(error) });

            return;
        }

        if (this.disposed) {
            this.release();

            return;
        }

        const reply = await this.post(
            RecitationController.store.url(),
            JSON.stringify(this.options.target),
        );

        if (this.disposed) {
            this.release();

            return;
        }

        if (!reply.ok) {
            this.release();
            this.update({
                phase: 'ready',
                exhausted: reply.data.error === 'quota_exhausted',
                error: messageFrom(
                    reply,
                    isTemporary(reply)
                        ? 'The recitation couldn’t start. Check your connection and try again.'
                        : 'This can’t be recited. It may have been changed or removed from your library.',
                ),
            });

            return;
        }

        this.sessionId = reply.data.id as string;

        try {
            this.beginRecording(this.stream);
        } catch {
            this.clearTimers();
            this.release();
            this.update({
                phase: 'ready',
                error: 'Recording couldn’t start. Check your microphone, then press Start again.',
            });

            return;
        }

        this.update({
            phase: 'listening',
            settings: {
                threshold: reply.data.threshold as number,
            },
        });

        // Auto-end relies on following along live, so with live feedback off the user
        // ends the recitation themselves.
        if (this.options.preferences.live_feedback) {
            void this.startLive();
        }
    }

    /**
     * Go to the next card, or end the recitation if there isn't one.
     */
    next(): void {
        if (this.options.cards === 0) {
            this.end();
        } else if (this.canLeaveCard()) {
            this.keepAnswer(this.takeRecording());
            this.leaveCard();
        }
    }

    /**
     * The user doesn't know this card. It counts as missed, and there's
     * nothing to transcribe.
     */
    skipCard(): void {
        if (this.canLeaveCard()) {
            this.dropRecording();
            this.keepAnswer(null);
            this.leaveCard();
        }
    }

    /**
     * Grade the cards answered so far, and leave the rest alone, including
     * the one being answered.
     */
    stopEarly(): void {
        if (this.state.phase === 'listening' && this.answers.length > 0) {
            this.dropRecording();
            this.finishCards();
        }
    }

    /**
     * Grade what was recorded before the microphone stopped.
     */
    submitInterrupted(): void {
        if (this.state.phase !== 'interrupted') {
            return;
        }

        if (this.options.cards > 0 && this.recording) {
            this.keepAnswer(Promise.resolve(this.recording));
        }

        void this.submit();
    }

    async hint(): Promise<void> {
        // Each hint costs a word, so a second press while one loads is ignored.
        if (
            this.state.phase !== 'listening' ||
            this.state.hinting ||
            !this.sessionId
        ) {
            return;
        }

        const { card } = this.state;

        this.update({ hinting: true });

        // Unless live feedback is working, the server hasn't heard how far the
        // user got.
        const now = performance.now();
        const sendAudio =
            !(this.liveReady && !this.state.livePaused) &&
            this.chunks.length > 0 &&
            now - this.lastHintAudioAt > HINT_AUDIO_GAP_MS;

        const form = sendAudio
            ? this.audioForm(
                  new Blob(this.chunks, { type: this.recorder?.mimeType }),
              )
            : new FormData();

        if (this.options.cards > 0) {
            form.append('card', String(card));
        }

        const reply = await this.post(
            RecitationController.hint.url(this.sessionId),
            form,
        );

        if (sendAudio && reply.ok) {
            this.lastHintAudioAt = now;
        }

        this.update({ hinting: false });

        // It was for a card that's since been answered.
        if (this.state.phase !== 'listening' || card !== this.state.card) {
            return;
        }

        if (!reply.ok) {
            this.update({
                error: messageFrom(reply, 'The hint couldn’t be loaded.'),
            });

            return;
        }

        this.update({
            error: null,
            hints:
                typeof reply.data.word === 'string'
                    ? [...this.state.hints, reply.data.word]
                    : this.state.hints,
        });
    }

    keepGoing(): void {
        this.lastSoundAt = performance.now();
        this.update({ stalled: false });
    }

    /**
     * Resubmit the recording that's still in memory, without reciting again.
     */
    retry(): void {
        if (this.state.phase === 'failed' && this.state.canRetry) {
            void this.submit();
        }
    }

    /**
     * Leaving the page discards an unfinished attempt, ungraded (§5.9).
     */
    dispose(): void {
        this.disposed = true;

        if (this.recorder) {
            this.recorder.onstop = null;
        }

        this.clearTimers();
        this.stopLive();
        this.release();
    }

    private beginRecording(stream: MediaStream): void {
        this.startRecorder(stream);
        void this.keepAwake();
        document.addEventListener('visibilitychange', this.onVisible);

        this.audioContext = new AudioContext();
        // Started without a click (autostart), the context may begin suspended.
        void this.audioContext.resume();
        const analyser = this.audioContext.createAnalyser();
        analyser.fftSize = 2048;
        const source = this.audioContext.createMediaStreamSource(stream);
        source.connect(analyser);
        const samples = new Float32Array(analyser.fftSize);

        this.startedAt = performance.now();
        this.lastSoundAt = this.startedAt;
        this.cardShownAt = this.startedAt;

        this.timers = [
            window.setInterval(() => this.tick(analyser, samples), TICK_MS),
        ];
        this.liveInput = { context: this.audioContext, source };
    }

    private startRecorder(stream: MediaStream): void {
        const type = AUDIO_TYPES.find((candidate) =>
            MediaRecorder.isTypeSupported(candidate.mime),
        );
        // Its own, as the last recorder's final chunk arrives after it stops.
        const chunks: Blob[] = [];

        this.extension = type?.extension ?? 'webm';
        this.chunks = chunks;
        this.recorder = new MediaRecorder(stream, {
            mimeType: type?.mime,
            audioBitsPerSecond: 32000,
        });
        this.recorder.ondataavailable = (event) => {
            if (event.data.size > 0) {
                chunks.push(event.data);
            }
        };
        // Set before recording starts, as losing the microphone also stops it.
        this.recorder.onstop = () => this.recordingStopped();
        this.recorder.start(CHUNK_MS);
    }

    private end(): void {
        if (this.state.phase !== 'listening' || !this.recorder) {
            return;
        }

        this.update({ phase: 'submitting', stalled: false, error: null });
        this.recorder.stop();
    }

    private canLeaveCard(): boolean {
        return (
            this.state.phase === 'listening' &&
            this.recorder?.state === 'recording' &&
            performance.now() - this.cardShownAt >= NEW_CARD_MS
        );
    }

    /**
     * Stop recording this card and keep what was recorded.
     */
    private takeRecording(): Promise<Blob> {
        const { recorder, chunks } = this;

        return new Promise((resolve) => {
            if (recorder) {
                recorder.onstop = () =>
                    resolve(new Blob(chunks, { type: recorder.mimeType }));
                recorder.stop();
            }
        });
    }

    private dropRecording(): void {
        if (this.recorder) {
            this.recorder.onstop = null;

            if (this.recorder.state !== 'inactive') {
                this.recorder.stop();
            }
        }
    }

    private keepAnswer(recording: Promise<Blob> | null): void {
        const skipped = new FormData();
        skipped.append('skipped', '1');

        // Read now, as it's cleared for the next card.
        const fake = this.options.fakeTranscript();
        const answer: Answer = {
            card: this.state.card,
            form: recording
                ? recording.then((audio) => this.audioForm(audio, fake))
                : Promise.resolve(skipped),
            sending: null,
            saved: false,
        };

        this.answers.push(answer);

        // If this fails, it's tried again at the end.
        void this.sendAnswer(answer);
    }

    private sendAnswer(answer: Answer): Promise<Reply> {
        answer.sending ??= (async () => {
            const reply = await this.post(
                RecitationController.answer.url([
                    this.sessionId ?? '',
                    answer.card,
                ]),
                await answer.form,
            );

            answer.saved = reply.ok;
            answer.sending = null;

            return reply;
        })();

        return answer.sending;
    }

    private leaveCard(): void {
        const card = this.state.card + 1;

        if (card >= this.options.cards || !this.stream) {
            this.finishCards();

            return;
        }

        window.clearTimeout(this.liveTimer);
        this.liveTimer = undefined;
        this.options.clearFakeTranscript();
        this.heard = '';
        this.judged = '';
        this.reachedEnd = false;
        // The fake transcriber has no stream to reconnect.
        this.liveReady = this.liveReady && this.liveStream === null;
        this.liveStream?.restart();
        this.lastHintAudioAt = -Infinity;
        this.lastSoundAt = performance.now();
        this.cardShownAt = this.lastSoundAt;
        this.update({
            card,
            heard: '',
            progress: 0,
            hints: [],
            stalled: false,
            error: null,
        });

        try {
            this.startRecorder(this.stream);
        } catch {
            this.microphoneLost();
        }
    }

    private finishCards(): void {
        this.clearTimers();
        this.stopLive();
        this.update({ phase: 'submitting', stalled: false, error: null });
        // Turn the microphone off once the last recording is in, not once
        // everything has been graded.
        void Promise.all(this.answers.map((answer) => answer.form)).then(() =>
            this.release(),
        );
        void this.submit();
    }

    /**
     * Stopping early because the microphone was lost isn't the user's mistake,
     * so nothing is graded unless they ask (§5.9).
     */
    private recordingStopped(): void {
        this.clearTimers();
        this.stopLive();
        this.recording = new Blob(this.chunks, {
            type: this.recorder?.mimeType,
        });
        this.release();

        if (this.state.phase === 'submitting') {
            void this.submit();

            return;
        }

        this.microphoneLost();
    }

    private microphoneLost(): void {
        this.clearTimers();
        this.stopLive();
        this.release();
        this.update({
            phase: 'interrupted',
            stalled: false,
            error: 'Your microphone disconnected, so recording stopped. Nothing has been graded.',
        });
    }

    /**
     * Phones turn the screen off during a long recitation, which stops the
     * recording. Not every browser can prevent it.
     */
    private async keepAwake(): Promise<void> {
        try {
            const lock = await navigator.wakeLock?.request('screen');

            if (this.stream) {
                this.wakeLock = lock ?? null;
            } else {
                void lock?.release();
            }
        } catch {
            // Refused, for example to save battery.
        }
    }

    // The browser drops the lock whenever the page is hidden.
    private onVisible = (): void => {
        if (document.visibilityState === 'visible' && this.stream) {
            void this.keepAwake();
        }
    };

    /**
     * Stream the microphone and judge each word as it's heard (§5.9, §6.3).
     * With the fake transcriber there's no stream, so the typed transcript
     * stands in for what was heard.
     */
    private async startLive(): Promise<void> {
        const first = await this.requestStream();

        if (
            this.state.phase !== 'listening' ||
            this.disposed ||
            !this.liveInput
        ) {
            return;
        }

        const { context, source } = this.liveInput;

        if (first !== null && first.url === null) {
            this.liveReady = true;
            this.timers.push(
                window.setInterval(
                    () => this.hear(this.options.fakeTranscript()),
                    FAKE_LIVE_MS,
                ),
            );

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

        try {
            await this.liveStream.start(context, source, first?.url ?? null);
        } catch {
            this.stopLive();
            this.streamPaused = true;
            this.updateLivePaused();
        }
    }

    /**
     * A single-use stream URL; null if the server couldn't provide one.
     */
    private async requestStream(): Promise<{ url: string | null } | null> {
        if (!this.sessionId) {
            return null;
        }

        const reply = await this.post(
            RecitationController.stream.url(this.sessionId),
            new FormData(),
        );

        return reply.ok
            ? {
                  url:
                      typeof reply.data.url === 'string'
                          ? reply.data.url
                          : null,
              }
            : null;
    }

    private stopLive(): void {
        this.liveStream?.stop();
        this.liveStream = null;
        window.clearTimeout(this.liveTimer);
        this.liveTimer = undefined;
    }

    /**
     * Words arrive faster than they need judging, so keep one request in
     * flight, space them out, and always judge the latest text.
     */
    private hear(text: string): void {
        // New words are speech too, however quiet the microphone is.
        if (text !== this.heard) {
            this.lastSoundAt = performance.now();
            this.update({ heard: text });
        }

        this.heard = text;

        if (
            this.liveBusy ||
            this.liveTimer !== undefined ||
            text === this.judged
        ) {
            return;
        }

        const wait = this.lastLiveAt + LIVE_GAP_MS - performance.now();

        if (wait > 0) {
            this.liveTimer = window.setTimeout(() => {
                this.liveTimer = undefined;
                this.hear(this.heard);
            }, wait);

            return;
        }

        void this.sendLive(text);
    }

    private tick(analyser: AnalyserNode, samples: Float32Array<ArrayBuffer>) {
        analyser.getFloatTimeDomainData(samples);

        const rms = Math.sqrt(
            samples.reduce((sum, sample) => sum + sample * sample, 0) /
                samples.length,
        );
        const now = performance.now();
        const speaking = rms > SILENCE_RMS;
        // Speech sits around 0.01–0.2, so stretch that across the meter.
        const level = Math.round(Math.min(1, Math.sqrt(rms / 0.2)) * 20) / 20;

        if (level !== this.state.level) {
            this.update({ level });
        }

        if (speaking) {
            this.lastSoundAt = now;
        }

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
            stalled !== this.state.stalled
        ) {
            this.update({ elapsedSeconds, stalled });
        }
    }

    /**
     * Live results never affect the grade, so a failure only pauses the display.
     */
    private async sendLive(text: string): Promise<void> {
        if (!this.sessionId) {
            return;
        }

        const { card } = this.state;

        this.liveBusy = true;
        this.judged = text;
        this.lastLiveAt = performance.now();

        const reply = await this.post(
            RecitationController.live.url(this.sessionId),
            JSON.stringify({
                transcript: text,
                ...(this.options.cards > 0 ? { card } : {}),
            }),
        );

        this.liveBusy = false;

        if (this.state.phase !== 'listening') {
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
            this.update({
                progress: Math.max(
                    this.state.progress,
                    Number(reply.data.progress) || 0,
                ),
            });
        } else {
            // Try the same text again, after a pause, so auto-end isn't missed.
            this.judged = '';
            this.lastLiveAt = performance.now() + 1000;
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
     * A failed transcription is never scored, so retry, then let the user
     * try again rather than losing what they recited (§5.9).
     */
    private async submit(): Promise<void> {
        this.update({ phase: 'submitting', error: null });

        const reply = await this.sendForGrading();

        if (this.disposed || !this.sessionId) {
            return;
        }

        if (reply.ok) {
            this.options.onFinished(this.sessionId);

            return;
        }

        this.update({
            phase: 'failed',
            // Logging in again elsewhere, or waiting, can make these work.
            canRetry:
                isTemporary(reply) || [401, 419, 429].includes(reply.status),
            error: messageFrom(
                reply,
                isTemporary(reply)
                    ? 'We couldn’t process your recitation. Your recording is safe, so please try again.'
                    : 'This recording can’t be graded. Nothing was counted, so you can start over.',
            ),
        });
    }

    private async sendForGrading(): Promise<Reply> {
        const url = RecitationController.finish.url(this.sessionId ?? '');

        if (this.options.cards === 0) {
            const { recording } = this;

            return this.withRetries(() =>
                this.post(
                    url,
                    recording ? this.audioForm(recording) : new FormData(),
                ),
            );
        }

        for (const answer of this.answers) {
            // It may still be on its way from earlier.
            await answer.sending;

            const reply = answer.saved
                ? null
                : await this.withRetries(() => this.sendAnswer(answer));

            if (reply && !reply.ok) {
                return reply;
            }
        }

        return this.withRetries(() =>
            this.post(url, JSON.stringify({ answered: this.answers.length })),
        );
    }

    private async withRetries(send: () => Promise<Reply>): Promise<Reply> {
        let reply = await send();

        // Only a server or connection failure can succeed straight away.
        // Grading has already been retried by then, so the user decides.
        for (
            let attempt = 1;
            attempt < FINISH_ATTEMPTS &&
            isTemporary(reply) &&
            reply.data.error !== 'grading_failed' &&
            !this.disposed;
            attempt++
        ) {
            await new Promise((resolve) => setTimeout(resolve, 1000 * attempt));
            reply = await send();
        }

        return reply;
    }

    private audioForm(
        audio: Blob,
        fake = this.options.fakeTranscript(),
    ): FormData {
        const form = new FormData();

        form.append('audio', audio, `recitation.${this.extension}`);

        if (fake !== '') {
            form.append('fake_transcript', fake);
        }

        return form;
    }

    private async post(url: string, body: BodyInit): Promise<Reply> {
        const headers: Record<string, string> = {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        };

        if (typeof body === 'string') {
            headers['Content-Type'] = 'application/json';
        }

        try {
            const response = await fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers,
                body,
            });
            const data = (await response.json().catch(() => ({}))) as Record<
                string,
                unknown
            >;

            return { ok: response.ok, status: response.status, data };
        } catch {
            return { ok: false, status: 0, data: {} };
        }
    }

    private clearTimers(): void {
        this.timers.forEach((timer) => window.clearInterval(timer));
        this.timers = [];
    }

    private release(): void {
        this.stream?.getTracks().forEach((track) => track.stop());
        this.stream = null;
        void this.audioContext?.close();
        this.audioContext = null;
        this.liveInput = null;
        document.removeEventListener('visibilitychange', this.onVisible);
        void this.wakeLock?.release();
        this.wakeLock = null;
    }

    private update(changes: Partial<RecitationState>): void {
        this.state = { ...this.state, ...changes };

        if (!this.disposed) {
            this.options.onChange(this.state);
        }
    }
}

function isTemporary({ status }: Reply): boolean {
    return status === 0 || status >= 500;
}

/**
 * Only our own error replies have a code. Anything else, such as "Server
 * Error", comes from the framework and wouldn't help the user.
 */
function messageFrom(reply: Reply, fallback: string): string {
    if (
        typeof reply.data.error === 'string' &&
        typeof reply.data.message === 'string'
    ) {
        return reply.data.message;
    }

    switch (reply.status) {
        case 401:
        case 419:
            return 'You’ve been logged out. Log in again in another tab, then try again here.';
        case 429:
            return 'That’s too many requests at once. Wait a minute, then try again.';
        default:
            return fallback;
    }
}

export function microphoneError(error: unknown): string {
    switch (error instanceof DOMException ? error.name : '') {
        case 'NotFoundError':
        case 'OverconstrainedError':
            return 'No microphone was found. Connect one, then press Start again.';
        case 'NotReadableError':
        case 'AbortError':
            return 'Your microphone isn’t responding. Close any other app that’s using it, then press Start again.';
        default:
            return 'Tefillin can’t hear you yet. Allow microphone access in your browser, then press Start again.';
    }
}

export function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

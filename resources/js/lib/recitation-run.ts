import RecitationController from '@/actions/App/Http/Controllers/RecitationController';
import { LiveStream } from '@/lib/live-stream';

const LIVE_GAP_MS = 250;
const FAKE_LIVE_MS = 1000;
const TICK_MS = 250;
const CHUNK_MS = 1000;
const FINISH_ATTEMPTS = 3;
const SILENCE_RMS = 0.01;

// Browsers differ, so use the first one this browser can record.
const AUDIO_TYPES = [
    { mime: 'audio/webm;codecs=opus', extension: 'webm' },
    { mime: 'audio/mp4', extension: 'mp4' },
    { mime: 'audio/ogg;codecs=opus', extension: 'ogg' },
];

export type Judgment =
    | { status: 'correct' | 'wrong' | 'ignored' | 'hinted'; text: string }
    | { status: 'skipped' };

export type RecitationTarget = (
    | { passage_id: number }
    | { unit_ids: number[] }
) & {
    collection_id?: number;
};

export type RecitationState = {
    phase: 'ready' | 'starting' | 'listening' | 'submitting' | 'failed';
    judgments: Judgment[];
    hints: string[];
    elapsedSeconds: number;
    livePaused: boolean;
    stalled: boolean;
    exhausted: boolean;
    settings: { strictness: string; threshold: number } | null;
    error: string | null;
};

export const initialRecitationState: RecitationState = {
    phase: 'ready',
    judgments: [],
    hints: [],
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
    preferences: RecitationPreferences;
    onChange: (state: RecitationState) => void;
    onFinished: (sessionId: string) => void;
    fakeTranscript: () => string;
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

    private chunks: Blob[] = [];

    private recording: Blob | null = null;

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

    constructor(private options: Options) {}

    /**
     * @param strictness  Overrides the settings' strictness for this session only.
     */
    async start(strictness?: string): Promise<void> {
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
        } catch {
            this.update({
                phase: 'ready',
                error: 'Tefillin can’t hear you yet. Allow microphone access in your browser, then press Start again.',
            });

            return;
        }

        const reply = await this.post(
            RecitationController.store.url(),
            JSON.stringify({
                ...this.options.target,
                ...(strictness ? { strictness } : {}),
            }),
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
                    'The recitation couldn’t start. Check your connection and try again.',
                ),
            });

            return;
        }

        this.sessionId = reply.data.id as string;
        this.update({
            phase: 'listening',
            settings: {
                strictness: reply.data.strictness as string,
                threshold: reply.data.threshold as number,
            },
        });
        this.beginRecording(this.stream);
    }

    end(): void {
        if (this.state.phase !== 'listening' || !this.recorder) {
            return;
        }

        this.clearTimers();
        this.stopLive();
        this.update({ phase: 'submitting', stalled: false, error: null });

        this.recorder.onstop = () => {
            this.recording = new Blob(this.chunks, {
                type: this.recorder?.mimeType,
            });
            this.release();
            void this.submit();
        };
        this.recorder.stop();
    }

    async hint(): Promise<void> {
        if (this.state.phase !== 'listening' || !this.sessionId) {
            return;
        }

        // Without live feedback, the server hasn't heard how far the user got.
        const reply = await this.post(
            RecitationController.hint.url(this.sessionId),
            this.options.preferences.live_feedback || this.chunks.length === 0
                ? new FormData()
                : this.audioForm(
                      new Blob(this.chunks, { type: this.recorder?.mimeType }),
                  ),
        );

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
        if (this.state.phase === 'failed') {
            void this.submit();
        }
    }

    /**
     * Leaving the page discards an unfinished attempt, ungraded (§5.9).
     */
    dispose(): void {
        this.disposed = true;
        this.clearTimers();
        this.stopLive();
        this.release();
    }

    private beginRecording(stream: MediaStream): void {
        const type = AUDIO_TYPES.find((candidate) =>
            MediaRecorder.isTypeSupported(candidate.mime),
        );

        this.extension = type?.extension ?? 'webm';
        this.recorder = new MediaRecorder(stream, {
            mimeType: type?.mime,
            audioBitsPerSecond: 32000,
        });
        this.recorder.ondataavailable = (event) => {
            if (event.data.size > 0) {
                this.chunks.push(event.data);
            }
        };
        this.recorder.start(CHUNK_MS);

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

        this.timers = [
            window.setInterval(() => this.tick(analyser, samples), TICK_MS),
        ];

        // Auto-end relies on live judgments, so with live feedback off the user
        // ends the recitation themselves.
        if (this.options.preferences.live_feedback) {
            void this.startLive(this.audioContext, source);
        }
    }

    /**
     * Stream the microphone and judge each word as it's heard (§5.9, §6.3).
     * With the fake transcriber there's no stream, so the typed transcript
     * stands in for what was heard.
     */
    private async startLive(
        context: AudioContext,
        source: AudioNode,
    ): Promise<void> {
        const first = await this.requestStream();

        if (this.state.phase !== 'listening' || this.disposed) {
            return;
        }

        if (first !== null && first.url === null) {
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

        if (speaking) {
            this.lastSoundAt = now;
        }

        const silence = now - this.lastSoundAt;
        const { auto_end_seconds, stall_seconds } = this.options.preferences;

        if (this.reachedEnd && silence >= auto_end_seconds * 1000) {
            this.end();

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

        this.liveBusy = true;
        this.judged = text;
        this.lastLiveAt = performance.now();

        const reply = await this.post(
            RecitationController.live.url(this.sessionId),
            JSON.stringify({ transcript: text }),
        );

        this.liveBusy = false;

        if (this.state.phase !== 'listening') {
            return;
        }

        this.judgingFailed = !reply.ok;

        if (reply.ok) {
            this.reachedEnd = reply.data.reached_end === true;
            this.update({ judgments: reply.data.judgments as Judgment[] });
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
        if (!this.recording || !this.sessionId) {
            return;
        }

        this.update({ phase: 'submitting', error: null });

        let reply: Reply | null = null;

        for (let attempt = 0; attempt < FINISH_ATTEMPTS; attempt++) {
            if (attempt > 0) {
                await new Promise((resolve) =>
                    setTimeout(resolve, 1000 * attempt),
                );
            }

            reply = await this.post(
                RecitationController.finish.url(this.sessionId),
                this.audioForm(this.recording),
            );

            if (this.disposed) {
                return;
            }

            if (reply.ok) {
                this.options.onFinished(this.sessionId);

                return;
            }

            // Only a server or connection failure can succeed on a retry.
            if (reply.status !== 0 && reply.status < 500) {
                break;
            }
        }

        this.update({
            phase: 'failed',
            error: reply
                ? messageFrom(
                      reply,
                      'We couldn’t process your recitation. Your recording is safe, so please try again.',
                  )
                : null,
        });
    }

    private audioForm(audio: Blob): FormData {
        const form = new FormData();
        const fake = this.options.fakeTranscript();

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
    }

    private update(changes: Partial<RecitationState>): void {
        this.state = { ...this.state, ...changes };

        if (!this.disposed) {
            this.options.onChange(this.state);
        }
    }
}

function messageFrom(reply: Reply, fallback: string): string {
    return typeof reply.data.message === 'string' && reply.status !== 422
        ? reply.data.message
        : fallback;
}

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

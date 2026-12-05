import LearnController from '@/actions/App/Http/Controllers/LearnController';
import { LiveStream } from '@/lib/live-stream';
import { microphoneError, xsrfToken } from '@/lib/recitation-run';

const TICK_MS = 250;
const FAKE_MS = 1000;

type Options = {
    /** Everything heard since the last restart. */
    onTranscript: (text: string) => void;
    /** How loud the microphone is, 0–1. */
    onLevel: (level: number) => void;
    /** Why it can't listen, or null once it can. Learning goes on by hand. */
    onProblem: (message: string | null) => void;
    /** Without a Whisper key, what's typed in place of speech. */
    fakeTranscript: () => string;
};

/**
 * Listens while learning (§6.6). Unlike a recitation, nothing is recorded or
 * uploaded: the words are only streamed to the live transcriber, so the page
 * can ink in each word as it's said.
 */
export class LearnListener {
    private media: MediaStream | null = null;

    private context: AudioContext | null = null;

    private live: LiveStream | null = null;

    private timers: number[] = [];

    private stopped = false;

    constructor(private options: Options) {}

    async start(): Promise<void> {
        if (!navigator.mediaDevices?.getUserMedia) {
            this.options.onProblem(
                window.isSecureContext
                    ? 'This browser can’t listen. Read aloud and press Next round as you go.'
                    : 'Listening needs a secure (HTTPS) connection. Read aloud and press Next round as you go.',
            );

            return;
        }

        try {
            this.media = await navigator.mediaDevices.getUserMedia({
                audio: true,
            });
        } catch (error) {
            this.options.onProblem(microphoneError(error));

            return;
        }

        if (this.stopped) {
            this.release();

            return;
        }

        this.context = new AudioContext();
        void this.context.resume();
        const source = this.context.createMediaStreamSource(this.media);
        const analyser = this.context.createAnalyser();
        analyser.fftSize = 2048;
        source.connect(analyser);
        const samples = new Float32Array(analyser.fftSize);

        this.timers.push(
            window.setInterval(() => {
                analyser.getFloatTimeDomainData(samples);
                const rms = Math.sqrt(
                    samples.reduce((sum, sample) => sum + sample * sample, 0) /
                        samples.length,
                );
                // Speech sits around 0.01–0.2, as on the recite screen.
                this.options.onLevel(
                    Math.round(Math.min(1, Math.sqrt(rms / 0.2)) * 20) / 20,
                );
            }, TICK_MS),
        );

        const first = await this.requestUrl();

        if (this.stopped) {
            return;
        }

        if (first.fake) {
            this.timers.push(
                window.setInterval(
                    () =>
                        this.options.onTranscript(
                            this.options.fakeTranscript(),
                        ),
                    FAKE_MS,
                ),
            );

            return;
        }

        // Refused, such as when the day's allowance is used: the reason is
        // already shown, and learning goes on by hand.
        if (first.url === null) {
            return;
        }

        this.live = new LiveStream({
            renew: async () => (await this.requestUrl()).url,
            onTranscript: (text) => this.options.onTranscript(text),
            onPaused: (paused) =>
                this.options.onProblem(
                    paused
                        ? 'Listening is paused. Keep reading aloud, or press Next round.'
                        : null,
                ),
        });

        try {
            await this.live.start(this.context, source, first.url);
        } catch {
            this.live.stop();
            this.live = null;
            this.options.onProblem(
                'Listening isn’t working. Read aloud and press Next round as you go.',
            );
        }
    }

    /** Forget what's been heard, for the next round. */
    restart(): void {
        this.live?.restart();
    }

    stop(): void {
        this.stopped = true;
        this.timers.forEach((timer) => window.clearInterval(timer));
        this.timers = [];
        this.live?.stop();
        this.live = null;
        this.release();
    }

    private release(): void {
        this.media?.getTracks().forEach((track) => track.stop());
        this.media = null;
        void this.context?.close();
        this.context = null;
    }

    /**
     * A single-use stream URL. `fake` means the fake transcriber, which has no
     * stream; otherwise a null URL means one couldn't be had just now.
     */
    private async requestUrl(): Promise<{ url: string | null; fake: boolean }> {
        try {
            const response = await fetch(LearnController.stream.url(), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': xsrfToken(),
                },
                credentials: 'same-origin',
            });
            const data = (await response.json()) as {
                url?: unknown;
                message?: unknown;
            };

            if (response.ok) {
                return typeof data.url === 'string'
                    ? { url: data.url, fake: false }
                    : { url: null, fake: true };
            }

            if (typeof data.message === 'string') {
                this.options.onProblem(data.message);
            }
        } catch {
            this.options.onProblem(
                'Listening is paused. Keep reading aloud, or press Next round.',
            );
        }

        return { url: null, fake: false };
    }
}

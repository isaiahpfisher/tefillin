// The server's stream URL asks for this format (WhisperAiTranscriber::streamUrl).
const SAMPLE_RATE = 16000;
const FRAME_SAMPLES = SAMPLE_RATE / 10;
const MAX_BUFFERED_FRAMES = 100;
const RECONNECT_DELAYS_MS = [500, 1000, 2000, 4000, 8000];

/**
 * Turns the microphone into 100ms frames of 16 kHz mono 16-bit PCM. Each output
 * sample averages the input samples it covers, which is enough filtering for
 * speech. Inlined so it needs no separate build entry.
 */
const PCM_WORKLET = `
class Pcm16 extends AudioWorkletProcessor {
    constructor(options) {
        super();
        const { targetRate, frameSamples } = options.processorOptions;
        this.ratio = sampleRate / targetRate;
        this.frameSamples = frameSamples;
        this.needed = Math.round(frameSamples * this.ratio);
        this.input = new Float32Array(this.needed + 1024);
        this.length = 0;
    }

    process(inputs) {
        const channel = inputs[0] && inputs[0][0];

        if (!channel) {
            return true;
        }

        this.input.set(channel, this.length);
        this.length += channel.length;

        while (this.length >= this.needed) {
            const frame = new Int16Array(this.frameSamples);

            for (let i = 0; i < this.frameSamples; i++) {
                const start = Math.floor(i * this.ratio);
                const end = Math.max(start + 1, Math.floor((i + 1) * this.ratio));
                let sum = 0;

                for (let j = start; j < end; j++) {
                    sum += this.input[j];
                }

                const sample = Math.max(-1, Math.min(1, sum / (end - start)));
                frame[i] = sample * 0x7fff;
            }

            this.port.postMessage(frame.buffer, [frame.buffer]);
            this.input.copyWithin(0, this.needed, this.length);
            this.length -= this.needed;
        }

        return true;
    }
}

registerProcessor('pcm16', Pcm16);
`;

type Options = {
    /** A fresh single-use stream URL, or null if one couldn't be had. */
    renew: () => Promise<string | null>;
    /** Everything heard so far, including words still being decided. */
    onTranscript: (text: string) => void;
    onPaused: (paused: boolean) => void;
};

type Turn = { type: 'Turn'; turn_order: number; transcript: string };

/**
 * Streams the microphone to the realtime transcriber and reports the words as
 * they're heard (§5.9). The browser connects with a single-use URL from our
 * server, so our key never reaches it. If the connection drops, audio is held
 * for a few seconds while it reconnects with a fresh URL.
 */
export class LiveStream {
    private socket: WebSocket | null = null;

    private worklet: AudioWorkletNode | null = null;

    private held: ArrayBuffer[] = [];

    /** Turns from earlier connections, whose numbering starts over. */
    private earlier: string[] = [];

    private turns: string[] = [];

    private failures = 0;

    private retryTimer: number | undefined;

    private stopped = false;

    /** Goes up on restart, so a connection asked for before it isn't used. */
    private generation = 0;

    constructor(private options: Options) {}

    async start(
        context: AudioContext,
        source: AudioNode,
        url: string | null,
    ): Promise<void> {
        const module = URL.createObjectURL(
            new Blob([PCM_WORKLET], { type: 'text/javascript' }),
        );

        try {
            await context.audioWorklet.addModule(module);
        } finally {
            URL.revokeObjectURL(module);
        }

        if (this.stopped) {
            return;
        }

        this.worklet = new AudioWorkletNode(context, 'pcm16', {
            processorOptions: {
                targetRate: SAMPLE_RATE,
                frameSamples: FRAME_SAMPLES,
            },
        });
        this.worklet.port.onmessage = (event: MessageEvent<ArrayBuffer>) =>
            this.send(event.data);
        // Some browsers only run nodes that lead to the speakers. The worklet
        // writes no output, so this plays silence.
        source.connect(this.worklet).connect(context.destination);

        if (url) {
            this.connect(url);
        } else {
            this.retry();
        }
    }

    /**
     * Forget what's been heard and listen afresh, on a new connection so late
     * words from before can't arrive as part of what comes next. Audio is held
     * while it connects.
     */
    restart(): void {
        // Not connected for the first time yet, so there's nothing to forget.
        if (!this.worklet || this.stopped) {
            return;
        }

        this.generation++;
        window.clearTimeout(this.retryTimer);
        this.disconnect();
        this.held = [];
        this.earlier = [];
        this.turns = [];
        this.failures = 0;
        void this.renew();
    }

    /**
     * Streaming is billed by the second, so close as soon as recording ends.
     */
    stop(): void {
        this.stopped = true;
        window.clearTimeout(this.retryTimer);

        if (this.worklet) {
            this.worklet.port.onmessage = null;
            this.worklet.disconnect();
            this.worklet = null;
        }

        this.disconnect();
        this.held = [];
    }

    private disconnect(): void {
        const socket = this.socket;
        this.socket = null;

        if (socket?.readyState === WebSocket.OPEN) {
            socket.send(JSON.stringify({ type: 'Terminate' }));
        }

        socket?.close();
    }

    private connect(url: string): void {
        const socket = new WebSocket(url);
        socket.binaryType = 'arraybuffer';
        this.socket = socket;

        socket.onopen = () => {
            this.held.forEach((frame) => socket.send(frame));
            this.held = [];
        };

        socket.onmessage = (event: MessageEvent) => {
            if (typeof event.data !== 'string' || this.socket !== socket) {
                return;
            }

            const message = parse(event.data);

            if (message?.type === 'Begin') {
                this.failures = 0;
                this.options.onPaused(false);
            } else if (isTurn(message)) {
                this.turns[message.turn_order] = message.transcript;
                this.options.onTranscript(
                    [...this.earlier, ...this.turns]
                        .filter((text) => text)
                        .join(' '),
                );
            }
        };

        socket.onclose = () => {
            if (this.stopped || this.socket !== socket) {
                return;
            }

            this.socket = null;
            this.earlier.push(...this.turns.filter((text) => text));
            this.turns = [];
            this.retry();
        };
    }

    private retry(): void {
        this.options.onPaused(true);

        const delay =
            RECONNECT_DELAYS_MS[
                Math.min(this.failures, RECONNECT_DELAYS_MS.length - 1)
            ];
        this.failures++;

        this.retryTimer = window.setTimeout(() => void this.renew(), delay);
    }

    private async renew(): Promise<void> {
        const { generation } = this;
        const url = await this.options.renew();

        if (this.stopped || generation !== this.generation) {
            return;
        }

        if (url) {
            this.connect(url);
        } else {
            this.retry();
        }
    }

    private send(frame: ArrayBuffer): void {
        if (this.socket?.readyState === WebSocket.OPEN) {
            this.socket.send(frame);

            return;
        }

        this.held.push(frame);

        if (this.held.length > MAX_BUFFERED_FRAMES) {
            this.held.shift();
        }
    }
}

function parse(data: string): { type?: unknown } | null {
    try {
        const message: unknown = JSON.parse(data);

        return typeof message === 'object' && message !== null
            ? (message as { type?: unknown })
            : null;
    } catch {
        return null;
    }
}

function isTurn(message: unknown): message is Turn {
    const turn = message as Partial<Turn> | null;

    return (
        turn?.type === 'Turn' &&
        typeof turn.transcript === 'string' &&
        typeof turn.turn_order === 'number'
    );
}

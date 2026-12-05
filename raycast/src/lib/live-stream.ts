// The web app's LiveStream (resources/js/lib/live-stream.ts) for Node: the
// recorder already gives 16 kHz PCM frames, so there's no audio worklet.

const MAX_BUFFERED_FRAMES = 100;
const RECONNECT_DELAYS_MS = [500, 1000, 2000, 4000, 8000];

type Options = {
    /** A fresh single-use stream URL, or null if one couldn't be had. */
    renew: () => Promise<string | null>;
    /** Everything heard so far, including words still being decided. */
    onTranscript: (text: string) => void;
    onPaused: (paused: boolean) => void;
};

type Turn = { type: "Turn"; turn_order: number; transcript: string };

/**
 * Streams the microphone to the realtime transcriber and reports the words as
 * they're heard (§5.9). It connects with a single-use URL from our server, so
 * our key never reaches it. If the connection drops, audio is held for a few
 * seconds while it reconnects with a fresh URL.
 */
export class LiveStream {
    private socket: WebSocket | null = null;

    private held: Buffer[] = [];

    /** Turns from earlier connections, whose numbering starts over. */
    private earlier: string[] = [];

    private turns: string[] = [];

    private failures = 0;

    private retryTimer: ReturnType<typeof setTimeout> | undefined;

    private stopped = false;

    /** Goes up on restart, so a connection asked for before it isn't used. */
    private generation = 0;

    constructor(private options: Options) {}

    start(url: string | null): void {
        if (url) {
            this.connect(url);
        } else {
            this.retry();
        }
    }

    send(frame: Buffer): void {
        if (this.stopped) {
            return;
        }

        if (this.socket?.readyState === WebSocket.OPEN) {
            this.socket.send(frame);

            return;
        }

        this.held.push(frame);

        if (this.held.length > MAX_BUFFERED_FRAMES) {
            this.held.shift();
        }
    }

    /**
     * Forget what's been heard and listen afresh, on a new connection so late
     * words from before can't arrive as part of what comes next.
     */
    restart(): void {
        if (this.stopped) {
            return;
        }

        this.generation++;
        clearTimeout(this.retryTimer);
        this.disconnect();
        this.held = [];
        this.earlier = [];
        this.turns = [];
        this.failures = 0;
        void this.renew();
    }

    /** Streaming is billed by the second, so close as soon as recording ends. */
    stop(): void {
        this.stopped = true;
        clearTimeout(this.retryTimer);
        this.disconnect();
        this.held = [];
    }

    private disconnect(): void {
        const socket = this.socket;
        this.socket = null;

        if (socket?.readyState === WebSocket.OPEN) {
            socket.send(JSON.stringify({ type: "Terminate" }));
        }

        socket?.close();
    }

    private connect(url: string): void {
        const socket = new WebSocket(url);
        socket.binaryType = "arraybuffer";
        this.socket = socket;

        socket.onopen = () => {
            this.held.forEach((frame) => socket.send(frame));
            this.held = [];
        };

        socket.onmessage = (event: MessageEvent) => {
            if (typeof event.data !== "string" || this.socket !== socket) {
                return;
            }

            const message = parse(event.data);

            if (message?.type === "Begin") {
                this.failures = 0;
                this.options.onPaused(false);
            } else if (isTurn(message)) {
                this.turns[message.turn_order] = message.transcript;
                this.options.onTranscript([...this.earlier, ...this.turns].filter((text) => text).join(" "));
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

        const delay = RECONNECT_DELAYS_MS[Math.min(this.failures, RECONNECT_DELAYS_MS.length - 1)];
        this.failures++;

        this.retryTimer = setTimeout(() => void this.renew(), delay);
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
}

function parse(data: string): { type?: unknown } | null {
    try {
        const message: unknown = JSON.parse(data);

        return typeof message === "object" && message !== null ? (message as { type?: unknown }) : null;
    } catch {
        return null;
    }
}

function isTurn(message: unknown): message is Turn {
    const turn = message as Partial<Turn> | null;

    return turn?.type === "Turn" && typeof turn.transcript === "string" && typeof turn.turn_order === "number";
}

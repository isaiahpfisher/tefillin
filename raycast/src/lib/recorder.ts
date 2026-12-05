import { environment } from "@raycast/api";
import { type ChildProcessWithoutNullStreams, spawn } from "node:child_process";
import { chmodSync } from "node:fs";
import { join } from "node:path";
import { createInterface } from "node:readline";

/** 16 kHz mono 16-bit PCM, the format the realtime transcriber asks for. */
export const SAMPLE_RATE = 16_000;

type Events = {
    /** 100 ms of audio, and how loud it was (RMS, 0–1). */
    onFrame: (pcm: Buffer, rms: number) => void;
    /** The microphone stopped by itself, such as being unplugged. */
    onLost: (message: string) => void;
};

type Message =
    | { type: "ready"; device: string }
    | { type: "frame"; pcm: string; rms: number }
    | { type: "error"; code: string; message: string }
    | { type: "stopped" };

/**
 * The microphone, through recorder/Recorder.swift: Raycast runs extensions in
 * Node, which can't open it. Raycast asks for permission the first time.
 */
export class Recorder {
    private child: ChildProcessWithoutNullStreams | null = null;

    private stopping: Promise<void> | null = null;

    constructor(private events: Events) {}

    /** Resolves with the microphone's name once it's listening. */
    start(): Promise<string> {
        const binary = join(environment.assetsPath, "tefillin-recorder");

        try {
            // Raycast may copy assets without their executable bit.
            chmodSync(binary, 0o755);
        } catch {
            return Promise.reject(new Error("The recorder is missing. Run `npm run recorder` in the raycast folder."));
        }

        return new Promise((resolve, reject) => {
            const child = spawn(binary, [], { stdio: "pipe" });
            let ready = false;
            let stopped = false;

            this.child = child;

            createInterface({ input: child.stdout }).on("line", (line) => {
                const message = parse(line);

                switch (message?.type) {
                    case "ready":
                        ready = true;
                        resolve(message.device);
                        break;
                    case "frame":
                        this.events.onFrame(Buffer.from(message.pcm, "base64"), message.rms);
                        break;
                    case "error":
                        stopped = true;

                        if (ready) {
                            this.events.onLost(message.message);
                        } else {
                            reject(new Error(message.message));
                        }
                        break;
                    case "stopped":
                        stopped = true;
                        break;
                }
            });

            child.on("error", () =>
                reject(new Error("The recorder couldn’t start. Run `npm run recorder` in the raycast folder.")),
            );
            child.on("exit", () => {
                this.child = null;

                if (!ready) {
                    reject(new Error("The microphone couldn’t start. Check it’s connected, then try again."));
                } else if (!stopped && !this.stopping) {
                    this.events.onLost("Your microphone disconnected, so recording stopped. Nothing has been graded.");
                }
            });
        });
    }

    /** Stops listening. Resolves once the last frame has arrived. */
    stop(): Promise<void> {
        const child = this.child;

        if (!child) {
            return Promise.resolve();
        }

        this.stopping ??= new Promise((resolve) => {
            child.on("exit", () => resolve());
            child.stdin.write("stop\n");
            // Never leave the microphone on.
            setTimeout(() => child.kill(), 2_000);
        });

        return this.stopping;
    }

    /** Stops at once, dropping anything not yet sent. */
    kill(): void {
        this.child?.kill();
        this.child = null;
    }
}

function parse(line: string): Message | null {
    try {
        return JSON.parse(line) as Message;
    } catch {
        return null;
    }
}

/** The PCM frames as a WAV file, for uploading. */
export function wav(frames: Buffer[]): Buffer {
    const data = Buffer.concat(frames);
    const header = Buffer.alloc(44);

    header.write("RIFF", 0);
    header.writeUInt32LE(36 + data.length, 4);
    header.write("WAVE", 8);
    header.write("fmt ", 12);
    header.writeUInt32LE(16, 16);
    header.writeUInt16LE(1, 20); // PCM
    header.writeUInt16LE(1, 22); // mono
    header.writeUInt32LE(SAMPLE_RATE, 24);
    header.writeUInt32LE(SAMPLE_RATE * 2, 28);
    header.writeUInt16LE(2, 32);
    header.writeUInt16LE(16, 34);
    header.write("data", 36);
    header.writeUInt32LE(data.length, 40);

    return Buffer.concat([header, data]);
}

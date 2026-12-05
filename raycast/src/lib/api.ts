import { getPreferenceValues } from "@raycast/api";
import { existsSync, readFileSync } from "node:fs";
import http from "node:http";
import https from "node:https";
import { homedir } from "node:os";
import { join } from "node:path";
import tls from "node:tls";

/**
 * Talks to Tefillin's API (routes/api.php) with the token from Settings ›
 * Raycast. Uses node:http rather than fetch so a local Herd site, whose
 * certificate Node doesn't trust, works without turning checks off.
 */

type Preferences = { server: string; token: string };

export type Reply<T = Record<string, unknown>> = { ok: boolean; status: number; data: T };

export type FilePart = { name: string; filename: string; type: string; data: Buffer };

type Body = { json: unknown } | { fields?: Record<string, string>; files?: FilePart[] };

// Herd signs its .test sites with its own certificate authority.
const HERD_CA = join(homedir(), "Library/Application Support/Herd/config/valet/CA/LaravelValetCASelfSigned.pem");

let localAgent: https.Agent | null = null;

function preferences(): Preferences {
    return getPreferenceValues<Preferences>();
}

export function serverUrl(): URL {
    const server = preferences().server.trim().replace(/\/+$/, "");

    return new URL(/^https?:\/\//.test(server) ? server : `https://${server}`);
}

/** A page of the web app, for "Open in Tefillin". */
export function webUrl(path: string): string {
    return new URL(path.replace(/^\//, ""), `${serverUrl().href.replace(/\/?$/, "/")}`).href;
}

function agentFor(url: URL): https.Agent | undefined {
    const isLocal = url.hostname.endsWith(".test") || url.hostname === "localhost";

    if (url.protocol !== "https:" || !isLocal || !existsSync(HERD_CA)) {
        return undefined;
    }

    localAgent ??= new https.Agent({ ca: [...tls.rootCertificates, readFileSync(HERD_CA, "utf8")], keepAlive: true });

    return localAgent;
}

export function request<T = Record<string, unknown>>(method: string, path: string, body?: Body): Promise<Reply<T>> {
    const url = new URL(`api/${path.replace(/^\//, "")}`, serverUrl().href.replace(/\/?$/, "/"));
    const headers: Record<string, string> = {
        Accept: "application/json",
        Authorization: `Bearer ${preferences().token.trim()}`,
    };
    let payload: Buffer | null = null;

    if (body && "json" in body) {
        payload = Buffer.from(JSON.stringify(body.json));
        headers["Content-Type"] = "application/json";
    } else if (body) {
        const form = multipart(body.fields ?? {}, body.files ?? []);
        payload = form.body;
        headers["Content-Type"] = form.type;
    }

    if (payload) {
        headers["Content-Length"] = String(payload.length);
    }

    const send = url.protocol === "http:" ? http.request : https.request;

    return new Promise((resolve) => {
        const req = send(url, { method, headers, agent: agentFor(url) }, (response) => {
            const chunks: Buffer[] = [];

            response.on("data", (chunk: Buffer) => chunks.push(chunk));
            response.on("end", () => {
                const status = response.statusCode ?? 0;
                let data = {} as T;

                try {
                    data = JSON.parse(Buffer.concat(chunks).toString("utf8")) as T;
                } catch {
                    // Not JSON, such as a proxy's error page.
                }

                resolve({ ok: status >= 200 && status < 300, status, data });
            });
            response.on("error", () => resolve({ ok: false, status: 0, data: {} as T }));
        });

        req.on("error", () => resolve({ ok: false, status: 0, data: {} as T }));
        // Grading can take a while: transcription, then Claude.
        req.setTimeout(180_000, () => req.destroy());

        if (payload) {
            req.write(payload);
        }

        req.end();
    });
}

/** GET that throws a readable error, for loading lists. */
export async function load<T>(path: string): Promise<T> {
    const reply = await request<T>("GET", path);

    if (!reply.ok) {
        throw new Error(messageFrom(reply as Reply, "Tefillin couldn’t load this. Try again in a moment."));
    }

    return reply.data;
}

function multipart(fields: Record<string, string>, files: FilePart[]): { body: Buffer; type: string } {
    const boundary = `----tefillin${Math.random().toString(16).slice(2)}`;
    const parts: Buffer[] = [];

    for (const [name, value] of Object.entries(fields)) {
        parts.push(Buffer.from(`--${boundary}\r\nContent-Disposition: form-data; name="${name}"\r\n\r\n${value}\r\n`));
    }

    for (const file of files) {
        parts.push(
            Buffer.from(
                `--${boundary}\r\nContent-Disposition: form-data; name="${file.name}"; filename="${file.filename}"\r\nContent-Type: ${file.type}\r\n\r\n`,
            ),
            file.data,
            Buffer.from("\r\n"),
        );
    }

    parts.push(Buffer.from(`--${boundary}--\r\n`));

    return { body: Buffer.concat(parts), type: `multipart/form-data; boundary=${boundary}` };
}

export function isTemporary({ status }: Reply): boolean {
    return status === 0 || status >= 500;
}

/**
 * Our own error replies have a code and a message written for the user.
 * Anything else is described by its status.
 */
export function messageFrom(reply: Reply, fallback: string): string {
    if (typeof reply.data.error === "string" && typeof reply.data.message === "string") {
        return reply.data.message;
    }

    switch (reply.status) {
        case 0:
            return `Tefillin can’t be reached at ${serverUrl().host}. Check your connection and the server in this extension’s preferences.`;
        case 401:
            return "Tefillin didn’t accept your token. Make a new one in Settings › Raycast, then paste it into this extension’s preferences.";
        case 404:
            return "This isn’t in your library any more. It may have been changed or removed.";
        case 429:
            return "That’s too many requests at once. Wait a minute, then try again.";
        default:
            return fallback;
    }
}

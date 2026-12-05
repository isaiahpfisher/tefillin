# Tefillin for Raycast

Recite from your Tefillin library without opening the browser. Pick a chapter or text, then a verse, card, section, what's due, or ones you've picked, and say it. Words appear as you're heard, with a progress line and a mic meter, and the results come back graded exactly as on the web: the server does the transcribing, grading and scheduling.

## Set up

1. In Tefillin, go to **Settings › Raycast** and choose **Make a token**. Copy it; it's only shown once.
2. Build and open the extension (needs the Xcode Command Line Tools for `swiftc`):

    ```sh
    cd raycast
    npm install
    npm run dev
    ```

3. In Raycast, open **Recite from Library**. Paste the token, and set the server to your Tefillin address (`https://tefillin.test` locally).
4. The first time you recite, macOS asks whether Raycast may use the microphone. Allow it. If you said no, turn it on in System Settings › Privacy & Security › Microphone.

## How it works

- **`src/lib/api.ts`** calls the API in `routes/api.php` with the token. A local Herd `.test` site is trusted through Herd's own certificate, without turning certificate checks off.
- **`recorder/Recorder.swift`** opens the microphone, which Node can't. It sends 16 kHz PCM frames and the level as JSON lines, and stops on `stop` or when the extension goes away. `npm run recorder` builds it into `assets/`.
- **`src/lib/recitation-run.ts`** is the web app's recitation run for Node: it streams live audio, follows along, asks for hints, sends each card's answer, and uploads the recording as WAV for grading.
- **`src/lib/markdown.ts`** shows the results as markdown, using the web app's `marks.ts` and `dates.ts`, so the marks follow DESIGN.md.

## Limits

- macOS only.
- A recording is uploaded as WAV, so it can be about 13 minutes at most (the transcriber takes 25 MB).
- With the fake transcriber (no transcription key in development), there are no live words. Recitations are still recorded and graded against the fake transcript.
- Learning, adding to your library, and progress stay on the web. **Open in Tefillin** (⌘O) goes there.

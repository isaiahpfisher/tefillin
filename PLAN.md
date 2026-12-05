# Tefillin — Build Plan

Working plan for scaffolding the app described in [spec.md](spec.md). Each chunk is small and ends with a **Verify** step. Tick boxes as chunks land.

**API keys:** we don't have Whisper or ESV keys yet. Every external call goes through an interface with a **fake driver** (the default when no key is set) and a **real HTTP driver** tested with `Http::fake()`. Adding a key to `.env` switches to the real driver with no code changes. Resolving a fake driver in production throws, so production can't quietly grade against fake transcripts.

---

## Phase 0 — Baseline

- [x] **0.1 App key.** Generate `APP_KEY` in local `.env` (it was empty, so every request 500'd).
- [x] **0.2 Test isolation.** Force phpunit.xml env values so variables exported in the shell (`APP_ENV=local`, `SESSION_DRIVER`, …) can't override the test environment.
      _Verify:_ `php artisan test` passes in a normal shell.
- [x] **0.3 Lint clean.** Run Pint on the starter-kit tests; give `composer types:check` a 1G phpstan memory limit.
      _Verify:_ `composer lint:check` and `vendor/bin/phpstan analyse` pass.
- [x] **0.4 Rename.** `APP_NAME=Tefillin` in `.env.example`.

## Phase 1 — External services behind interfaces (no keys needed)

- [x] **1.1 Config.** `config/services.php` gets `whisper` (driver, key, base URL, model) and `esv` (driver, key, base URL). Driver defaults to `fake` when the key is empty. `.env.example` documents the vars.
      _Verify:_ `php artisan config:show services.whisper` shows `driver => fake`.
- [x] **1.2 Transcriber contract + fake.** `App\Services\Transcription\Transcriber::transcribe(path, vocabulary): Transcript`. `FakeTranscriber` returns queued responses (tests) or a fixed default (dev) and can simulate failure.
      _Verify:_ unit tests for the fake.
- [x] **1.3 Whisper HTTP driver.** `WhisperTranscriber` posts multipart to an OpenAI-compatible `/audio/transcriptions` (`verbose_json` for duration). Vocabulary goes in the `prompt` param. It never sends passage text (§12). Errors throw `TranscriptionFailed`.
      _Verify:_ `Http::fake` tests cover the request shape, auth header, duration parsing, and failure.
- [x] **1.4 ESV contract + fake.** `App\Services\Esv\EsvClient::verses(book, chapter, from, to): array<int, string>`. The fake returns deterministic placeholder words per verse.
      _Verify:_ unit tests.
- [x] **1.5 ESV HTTP driver.** `HttpEsvClient` calls `api.esv.org/v3/passage/text` with `Token` auth, strips headings/footnotes, and splits on `[n]` verse markers. Never persisted.
      _Verify:_ `Http::fake` tests for parsing, the auth header, and failure.
- [x] **1.6 Container bindings + prod guard.** Bind both contracts by driver in `AppServiceProvider`. Resolving a fake in production throws.
      _Verify:_ feature tests resolve the right class per config, and the guard throws in production.
- [x] **1.7 Dev visibility.** Share `fakeServices` as an Inertia prop and show a small "Fake transcription / Fake ESV" badge in the sidebar so it's obvious in the browser.
      _Verify:_ feature test asserts the prop. Badge visible in `composer dev`.

## Phase 2 — Accounts (§9.1, §9.3)

- [x] **2.1 Time zone.** `users.timezone` column. Register form sends the browser's `Intl` zone. Editable in profile settings.
      _Verify:_ registration + profile tests.
- [x] **2.2 Day boundary.** `User::today()` / a `PracticeDay` helper that rolls over at 4:00 AM local time.
      _Verify:_ unit tests around 3:59/4:00 and across DST.
- [x] **2.3 Open registration** (spec v1.3). Remove the invite system (table, model, `invite:create`, register field, config flag). Anyone can sign up.
      _Verify:_ registration test passes with no invite. No `invite` references remain.
- [x] **2.4 No email verification** (spec v1.3). Remove the Fortify feature, `MustVerifyEmail`, the verify-email page, the profile resend link, and the `verified` route middleware.
      _Verify:_ a freshly registered user reaches the dashboard immediately. No `verif` references remain in app code.

## Phase 3 — Reference data and library schema (§2, §4)

- [x] **3.1 Books.** `App\Bible\Book` enum: 66 books, labels, abbreviations, and per-chapter verse counts (generated from the KJV dataset; standard English versification).
      _Verify:_ unit tests: 66 books, 1,189 chapters, 31,102 verses; `Rom`→Romans, `1 Cor`/`I Cor`/`First Corinthians`, `Ps`→Psalms; spot-check chapter lengths.
- [x] **3.2 Reference parser.** Parse `Rom 8:28–39; Ps 23; John 1:1–14; Rom 7:24–8:2` into per-chapter verse ranges (§4.4). Handles whole books, chapter ranges, cross-chapter ranges, and single-chapter books (`Jude 3`).
      _Verify:_ unit tests for each §4.4 row, plus clear errors for bad input.
- [x] **3.3 Translations + verses.** `translations` (code, name, source = local|esv) and `verses` (local text only). `bible:import` command. Seeder adds ESV plus the full KJV from `database/data/kjv.json.gz`.
      _Verify:_ import test with a tiny fixture. `migrate:fresh --seed` gives 31,102 KJV verses.
- [x] **3.4 Units, passages, documents.** Migrations, models, and factories for `units`, `passages`, `passage_unit`, `documents`, `sections`. All user-scoped and deleted with the account.
      _Verify:_ relationship tests, plus account deletion cascades.
- [x] **3.5 Collections + grading settings.** `collections` (strictness, threshold), polymorphic `collection_items`, and user default strictness/threshold. A resolver applies the collection's settings when practicing from it, or the strictest among the item's collections in the due queue (§4.6).
      _Verify:_ resolver tests: direct, via passage, via document, none (user default), strictest wins.
- [x] **3.6 Text resolver.** Batch-resolve unit text from `verses`, from `EsvClient` (in memory only), or from custom recitation text.
      _Verify:_ tests with the fake ESV, asserting nothing ESV-derived is written to the DB.
- [x] **3.7 ESV limit guard.** Block ESV passages over 500 verses or half the book, whichever is less (§4.3).
      _Verify:_ unit tests, including short books (e.g. a whole-chapter Jude passage is blocked).
- [x] **3.8 Add scripture action.** Parsed references become units and passages per the §4.4 table. Reuses existing units and passages. Enforces the ESV guard.
      _Verify:_ feature tests per §4.4 row, idempotent re-add, ESV over-limit rejected.

## Phase 4 — Grading engine (§5, pure PHP)

- [x] **4.1 Normalizer.** Case, punctuation, number words↔digits (including "an hundred and forty"), homophone canonicalization (curated seed list in `resources/data/homophones.php`).
- [x] **4.2 Aligner.** Word-level alignment → correct / missing / substituted / inserted.
- [x] **4.3 Restarts and self-corrections** (§5.4), plus spoken references (§6.2).
- [x] **4.4 Strictness.** Verbatim vs Standard function words and contractions (§5.3).
- [x] **4.5 Scoring.** Accuracy formula plus grade bands relative to threshold (§5.6–5.7), with exact integer band edges.
- [x] **4.6 Passage grading.** Skipped units and out-of-order units (§5.8). An out-of-order unit's words all count against the passage.
      _Verify (all):_ table-driven unit tests built from the spec's examples.

## Phase 5 — Scheduling (§3)

- [x] **5.1 FSRS.** FSRS-6 ported from py-fsrs, with no learning steps or fuzz.
      _Verify:_ against published FSRS test vectors.
- [x] **5.2 Review state.** Polymorphic `review_states` (unit | passage). First recitation sets the initial interval.
- [x] **5.3 Attempts.** `attempts` table with all §8.1 fields, including the target-as-graded and word diff. ESV attempts keep the transcript and word diff but no separate target text (spec v1.4).

## Phase 6 — Recitation API (§5.9, §6)

- [x] **6.1 Start session.** Returns the prompt only, never the target text (§1.4).
- [x] **6.2 Hint endpoint.** One word at a time, and it records the hint.
- [x] **6.3 Live endpoint.** Streamed text → judgments only. Rate-limited. Doesn't count toward quota.
- [x] **6.4 Finish endpoint.** Full audio → grade, schedule, attempt. A transcription failure leaves the schedule untouched.
- [x] **6.5 Usage quota.** Daily seconds per user (default 60 min, 4 AM rollover). Start is blocked when exhausted.
      _Verify (all):_ feature tests with `FakeTranscriber` scripted transcripts.

## Phase 7 — Frontend (§6–8, §10)

- [x] 7.0 Index Card design system: theme tokens, fonts, landing page, card and grade components
- [x] 7.1 Library tree + add-by-reference
- [x] 7.1a Browse picker: pick a book, then check off chapters or verse ranges (§4.4)
- [x] 7.1b Collections: create, add items, strictness and threshold per collection (§4.6)
- [x] 7.1c Library actions: archive and delete items
- [x] 7.2 Custom text import with auto-split editor
- [x] 7.2a Edit a saved custom text: keep the schedule, offer "Reset schedule", and treat split or merge as new units (§4.5)
- [x] 7.3 Recitation screen (MediaRecorder, live judgments, hint key, auto-end/stall)
- [x] 7.4 Results screen
- [x] 7.5 Home: due today, grouped into runs
- [x] 7.6 History and progress views
- [x] 7.7 Settings (default translation, strictness, threshold, live feedback, timings, usage today)
- [x] 7.8 ESV copyright footer on every ESV screen

## Phase 8 — Polish

- [x] 8.1 Live alignment: unreached words aren't skipped words, so a repeated word can't end a recitation early
- [x] 8.2 Recording: lost microphone, safe shortcuts, hints without live feedback, clear errors, leave warning, screen kept awake
- [x] 8.3 Results: new marks, key, verdict, list of mistakes, overview of a passage, next item due
- [x] 8.4 ESV off by default (`ESV_ENABLED`), and the verses it leaves out
- [x] 8.5 Today in Bible order with passages first. Deleting a passage no longer adds recitations
- [x] 8.6 References with commas, and references that reuse the book before them
- [x] 8.7 Custom text editor: add, reorder, undo a delete, unsaved changes, every error shown
- [x] 8.8 Privacy page and sign-up notice, sign-up limit, icons, page descriptions
- [x] 8.9 Accessibility: page headings, linked form errors, named links, screen-reader text on marks
- [x] 8.10 Frontend tests (`npm run test`) and browser tests (`npm run test:browser`), both in CI
- [x] 8.11 Questions are answered one card at a time, each recorded and graded on its own. Reading the question aloud is ignored
- [x] 8.12 How much meaning was kept sets the grade in Meaning mode. Passing scores of 90% or more are Good
- [x] 8.13 What the user said is always shown in full, live and in results and history
- [x] 8.14 Meaning mode accepts other names that clearly mean the same, such as "God" for "the LORD"
- [x] 8.15 Landing page matches the app: current marks, real KJV samples, and what Meaning mode does
- [x] 8.16 Custom text sections can be added, started at any item, and combined in the editor. Collections link to it, and combining keeps all history
- [x] 8.17 Westminster Shorter Catechism and four creeds built in, like the KJV (§4.5)

## Phase 9 — Claude grading and a simpler library (branch `different-comparison`)

Grading by word alignment, strictness levels, and the local meaning model was hard to predict and hard to explain. Claude now grades, and the library is cut down to the Bible and texts (spec v2.0).

- [x] 9.1 `Judge` interface with `ClaudeJudge` (Anthropic PHP SDK, `claude-opus-5-5`, structured JSON output, cached instructions in `resources/prompts/judge.md`) and `FakeJudge`. `CLAUDE_DRIVER` picks one, defaulting to `claude` when `CLAUDE_API_KEY` is set. Tests always use the fake
- [x] 9.2 Verdicts: a 0–100 score per verse or card, what was said for it, a summary, and notes (changed, missed, added, moved; counted or not). Stored on attempts in place of the word comparison
- [x] 9.3 `php artisan judge:eval` checks Claude against labelled cases in `tests/Fixtures/judge/cases.json`
- [x] 9.4 Strictness, Meaning mode, `meaning-service/`, and the homophone and function-word lists removed. The aligner only follows along live
- [x] 9.5 Passages and collections removed. Each verse and card has one schedule; a chapter or section is recited together but graded per item
- [x] 9.6 Built-in creeds and catechisms became starter texts, copied into an ordinary document
- [x] 9.7 Home: the next item due as a deck with one button, a streak and memorized count, and one-click first verses
- [x] 9.8 Library: chapters and texts as tiles with a memory bar; one page per chapter or text to recite all, what's due, picked items, or one
- [x] 9.9 Add page with tabs for the Bible, creeds and catechisms, and your own text
- [x] 9.10 Recite: the words heard, a progress line, and a mic meter. Results: a stamped score, a pencil margin note, marks placed from Claude's notes, and every note listed
- [x] 9.11 Demo seeder rebuilt with real Claude-shaped verdicts

**Assumptions made without asking** (revisit any of them):

- Default passing score is 85%, Good from 90%, Easy from 98%. Claude is forgiving, so 95% would fail too much.
- Each hinted word costs its share of the verse or card (100 ÷ words), applied after Claude's score.
- Effort is `low` (`CLAUDE_EFFORT`): grading is short and well specified, and it keeps results fast and cheap.
- If Claude fails, nothing is graded; the transcript is kept so trying again doesn't transcribe twice.
- Existing passages, collections, and strictness settings are dropped by the migration. Verses and their history are kept.
- A recitation covers one chapter or one section, as before.
- Claude sees the transcript and the text, never the audio. The privacy page and landing page say so.

## Phase 10 — ESV

- [x] 10.1 ESV turns on when `ESV_API_KEY` is set (`ESV_ENABLED=false` turns it off)
- [x] 10.2 Crossway's terms: one- and two-chapter books exempt from the half-book limit; the limit checked on every request; 60 a minute, 1,000 an hour, 5,000 a day for the whole app; at most 500 verses cached across recitations
- [x] 10.3 Notice on the recite screen too (hints show ESV words), "(ESV)" after a chapter's translation name, and a public copyright page with Crossway's full notice
- [x] 10.4 The demo's ESV texts are labelled "(ESV)", so they show the notice

**Assumptions:** the exemption for short books covers display as well as requests. Sending ESV text to Anthropic for grading isn't addressed by the terms, so it's allowed for now; ask Crossway before a public launch.

## Phase 11 — Grading mode

- [x] 11.1 Settings: grade on **Word for word** or **Meaning** (§5.10). The passing score is what makes it easier or harder
- [x] 11.2 Word for word never calls Claude: `WordForWord` runs the word aligner at Verbatim strictness and writes notes shaped like Claude's, so results, marks and trouble words work the same
- [x] 11.3 Claude grades Meaning only, and its instructions and `judge:eval` cases are for meaning
- [x] 11.4 A recitation keeps the mode it started with; the recite and results screens say which
- [x] 11.5 The demo account grades for meaning, since its verdicts are written as Claude's

**Assumptions:** Word for word is the default. Its score is the share of words right, less one per word added, with no extra weight for a word that changes the meaning. Homophones the transcriber can't tell apart (son/sun), restarts, and a reference or question read aloud stay free, since they aren't wording mistakes. A self-correction ("eternal, sorry, everlasting") counts. One passing score applies to both modes.

## Phase 12 — Find verses by description (§4.4)

- [x] 12.1 `InvalidReference::$noBook`: only input with no book it knows is searched; "Romans 99" keeps its error
- [x] 12.2 `VerseFinder` with `ClaudeVerseFinder`, `FakeVerseFinder` and `NoVerseFinder` (Cohere), bound by `CLAUDE_DRIVER`. Instructions in `resources/prompts/find-verses.md`
- [x] 12.3 `PassageSearch`: parser-checked references, at most 6, 60 verses each, no overlaps; text from `UnitText::forRange()`; references cached 7 days; 20 uncached searches an hour per user
- [x] 12.4 The reference box redirects a description to `library.add?find=…`, where results load deferred
- [x] 12.5 `PassageSuggestions`: one card per passage with its text, ticked unless already in the library, added through `library.add-ranges`
- [x] 12.6 Privacy page says what's sent to Claude

**Assumptions:** the same model and effort as grading. Searches are cached for everyone by their words, since they're about scripture, not the user. A passage may be up to 60 verses, so a whole chapter like Romans 8 fits but Psalm 119 doesn't.

## Phase 13 — Learning mode (§6.6)

- [x] 13.1 `LearnController`: `GET learn?units[]=` shows the text for one chapter or section, with no session, attempt or review. `POST learn/stream` gives a stream URL without a session, refused once the allowance is used. `BackLink` shared with recitations
- [x] 13.2 Memory aids: `MemoryAidWriter` with `ClaudeMemoryAidWriter`, `FakeMemoryAidWriter` and `NoMemoryAidWriter` (Cohere), bound by `CLAUDE_DRIVER`. `MemoryAids` reuses stored aids by text hash, writes at most 12 at once, never stores ESV API ones, and carries on without them if Claude fails. Deferred prop, so the page doesn't wait. Instructions in `resources/prompts/memory-aid.md`
- [x] 13.3 Browser: `fade.ts` (five rounds, nested blanks, first letters as Hide text), `follow-along.ts` (forgiving, three words of look-ahead, never jumps to a repeated word), `learn-listener.ts` (mic, level, `LiveStream`, typed text for the fake)
- [x] 13.4 Learn page: rounds, ink, next word, memory aid, "Recite it for real". Learn links on each row, "Learn these" when picked, "Learn the N new" at the top
- [x] 13.5 Tests: `tests/Feature/Learning`, `fade.test.ts`, `follow-along.test.ts`, `e2e/learn.spec.ts`. Playwright forces the fake Claude driver

**Assumptions:** learning records nothing, so it doesn't count toward the streak. Five rounds for every verse or card, however long. A near miss counts while learning, since nothing is graded. (Phase 14 adds new items to Today.)

## Phase 14 — UX overhaul (audit: claude.ai/artifact/Sbez5ngXSwAGXYXWiTmwjZ)

- [x] 14.1 Schedule (§3.2, §5.7): Hard below 98, Good from 98, Easy never automatic; 95% recall (97% "more often"), 180-day cap; only a day's first recitation moves the schedule (`Scheduler::apply`, `attempts.counted`, `interval_before`, `interval_after`); `tefillin:reschedule` replays history under the new rules
- [x] 14.2 Today (§7.1): `DueToday::plan()` gives reviews (30 at most, most at risk first, in reading order) then new items to learn, up to `users.new_per_day`; one "Start today's practice"; "Done for today" with "Learn one more"; recitations hand on to the next step, learn included
- [x] 14.3 Settings › Practice: "New a day" (0–5) and review pace (standard / more often)
- [x] 14.4 Focus screens: `FocusLayout`, `FocusBar`, `StepDots`, `KeyHints` on Recite and Learn; Learn shows full ink before listening; memory aid folded, opens after two revealed words
- [x] 14.5 Chapter and text pages: one status and one button per row, the rest in ⋯; "Select…" and "First letters"; one primary in the header; one-line sections, only those in progress open, a run not started folded
- [x] 14.6 Add: one box with a live preview (`library.preview`, `PassagePreview`), one translation toggle for the page, "Add and learn it now" / "Add for later", browse folded away
- [x] 14.7 Results: score once, schedule line ("Back in 19 days · was 8 days"), next step under the score, cards as tabs, "Learn it again" after a miss
- [x] 14.8 Progress: trimmed, 12-week calendar, quieter milestones, "practicing"; verse history shows the gaps between reviews
- [x] 14.9 Library: one list grouped "Needs you" / "Practicing" / "Memorized"
- [x] 14.10 Words and type: relative due dates everywhere (`whenDue`), due in blue not red, Courier only for references, lighter dark-mode cards

**Assumptions:** existing data needs `php artisan migrate`, then optionally `php artisan tefillin:reschedule` to rebuild schedules under the new rules. "Learn the next new one" learns one at a time, to match the daily pace. Learning still records nothing, so new items count as used only once recited.

## Phase 15 — Raycast extension (`raycast/`)

Browse the library, pick a verse, chapter, section or text, and recite it from Raycast, with live words, the progress line, mic level, hints, and graded results. The server stays authoritative: the extension is a second client of the same recitation API, and the target text still never reaches it during a recitation (§1.4).

- [x] 15.1 Tokens: Sanctum personal access tokens. Settings › Raycast creates one token ("Raycast"), shows it once, and can revoke it
- [x] 15.2 `/api` routes (`auth:sanctum`, no CSRF): library tree, a chapter, a text, what a recitation will cover, and the recitation endpoints (`store`, `stream`, `live`, `hint`, `answer`, `finish`). `Controller::page()` answers with JSON on `api/*`; the routes use empty subclasses in `Controllers\Api` so Wayfinder's web actions keep one URL each. Tests: `tests/Feature/Api/RaycastApiTest.php`
- [x] 15.3 Recorder: a Swift command-line program (`raycast/recorder/`, built with `swiftc`, no Xcode) that streams 16 kHz mono PCM and the mic level as JSON lines until told to stop. The extension keeps the audio and uploads it as WAV
- [x] 15.4 Extension: Library → chapter or text → Recite (one, all, due, or picked). The recite view shows the prompt, the words heard, the progress line and the mic level; results show the score, grade, marks in markdown, and every note. `marks.ts` and `dates.ts` are shared with the web app
- [x] 15.5 ESV notice on every Raycast view that shows ESV text (§4.3)

**Not yet verified in Raycast itself:** the recorder was built and its permission check run, but the microphone, live words, and a full recitation need trying in Raycast (`cd raycast && npm run dev`).

**Assumptions:** Raycast's Swift bridge (`extensions-swift-tools`) needs full Xcode and only does request–reply, so the recorder is a separate process instead. Audio is uploaded as 16 kHz WAV, so a recording is limited to about 13 minutes by Whisper's 25 MB upload limit. The extension is private (not in the Raycast Store). macOS only.

## Later

- ESV cache: `ESV_CACHE_STORE` defaults to `file`, which is on disk for the length of a recitation. Use an in-memory store (e.g. Redis) in production to match §4.3.
- Live abuse: streaming doesn't count toward the quota, so someone could start a session and only stream. Each stream URL needs a request to our server, which is rate-limited, and tokens are single-use, but a token's stream isn't capped by us. Consider a per-session limit on stream URLs, or counting stream time toward the quota.
- JSON export/import (§9.2), more public-domain imports (WEB, BSB), per-translation versification (e.g. ESV has 3 John 1:15 and Rev 12:18; ESV omits some verses like Matt 17:21), more `judge:eval` cases from real recitations, swapping in real keys.
- Learning streams aren't charged to the allowance either, and each needs a stream URL from `learn/stream` (rate-limited with recitations). Count learning stream time if it's abused.
- Fit FSRS weights to each person's own recitations; the defaults come from flashcard data, not spoken word-for-word text.
- shadcn Tabs (`@radix-ui/react-tabs`) could replace the hand-built `results-tabs.tsx`.
- Claude credit: the API account had no credit while this was built, so `judge:eval` hasn't been run against the real model yet.

# Tefillin — Product Specification

_Draft v1.4 · October 30, 2026_

## 1. Overview

Tefillin is a web app for memorizing Scripture and other texts by reciting them aloud. The user speaks a verse, passage, or custom text; the app transcribes the speech with Whisper, compares it to the source text, grades the attempt, and schedules the next review using spaced repetition.

### 1.1 Goals

- Grade spoken recitation against a source text, with user-configurable strictness.
- Schedule reviews with spaced repetition so material is reviewed on time.
- Support multiple Bible translations and user-supplied texts (catechisms, creeds, prayers).
- Track history and progress at the verse, passage, and overall level.

### 1.2 Non-goals (v1)

- Teaching or learning mode. Users come to Tefillin when they're ready to test themselves.
- Cloud or paid language models for grading. Meaning mode (§5.3) runs locally.
- Commercial distribution.
- Native mobile or desktop apps. The web app is responsive and works in mobile browsers, but there are no store apps.
- Offline use.

### 1.3 Platform and constraints

- **Platform:** web app. Desktop browsers are the primary target; mobile browsers are supported through a responsive layout.
- **Browsers:** current versions of Chrome, Edge, Firefox, and Safari. Recitation requires microphone access, which browsers grant only over HTTPS.
- **Accounts:** users sign in; all data is stored server-side and available on any device (§9).
- **Speech recognition:** Whisper via a hosted API, called from our server with **our** API key (§5.9). Users never supply keys.
- **Connectivity:** the app requires an internet connection.
- **Licensing:** non-commercial. ESV is used under Crossway's ESV API terms (see §4.3).

### 1.4 Architecture

| Layer         | Technology | Responsibilities                                                                                       |
| ------------- | ---------- | ------------------------------------------------------------------------------------------------------ |
| Backend       | Laravel    | Auth, database, FSRS scheduling, ESV API calls, Whisper API proxy, alignment and grading, usage quotas |
| Frontend      | React      | Library, home screen, recitation session, results, history                                             |
| UI components | shadcn/ui  | Shared component library and styling                                                                   |

Principles:

- **The server is authoritative for grading.** Alignment, scoring, and scheduling run in Laravel. The browser never computes a grade.
- **The target text is never sent to the browser during a recitation.** The client receives only the prompt, live judgments (§6.3), and hinted words one at a time. This keeps "judgment only, never reveals the target" true at the network level, not just in the UI.
- **API keys (Whisper, ESV) live only on the server.** For live feedback the browser streams to the transcription provider with a single-use token our server mints (§5.9), never the key itself.

---

## 2. Core concepts

| Term                | Definition                                                                                                                                                |
| ------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Unit**            | The atomic item that is graded and scheduled. A Bible verse, or one unit of a custom text (e.g., one catechism Q&A).                                      |
| **Prompt**          | Optional text shown to the user but not graded. For scripture, the reference ("Romans 8:28"); for custom text, user-defined (e.g., a catechism question). |
| **Recitation text** | The text the user must recite; what gets graded.                                                                                                          |
| **Passage**         | An ordered group of units within a single chapter (or custom-text section) that is also reviewed as a whole. Has its own schedule.                        |
| **Document**        | A custom text (e.g., Westminster Shorter Catechism). Structured as document → section (optional) → unit.                                                  |
| **Collection**      | A user-created named group of verses, passages, and/or custom documents (e.g., "Sermon on the Mount," "Catechism"). Carries strictness settings.          |
| **Translation**     | Each scripture unit belongs to exactly one translation.                                                                                                   |

---

## 3. Spaced repetition model

### 3.1 Hybrid scheduling

- **Units are scheduled individually.** Each unit has its own FSRS schedule and statistics.
- **Passages are scheduled separately.** Each passage has its own FSRS schedule, independent of its units, to test whether the user can recite the whole thing in order.
- A unit can belong to multiple passages and collections; it still has one schedule.

### 3.2 Algorithm

- FSRS, using four grades: **Again / Hard / Good / Easy**.
- Every recitation counts as a review, including free practice before an item is due. FSRS's handling of early reviews applies.

### 3.3 Entering the schedule

- There is no learning phase. A unit or passage enters the schedule on its **first recitation**, and that first grade sets its initial interval.

### 3.4 Grading is automatic and final

- Grades are derived **purely from accuracy** (§5). The user **cannot override** a grade.
- Pauses, hesitation, and timing do **not** affect the grade.

---

## 4. Library and content

### 4.1 Translations

- Each scripture unit is tied to exactly one translation.
- The same verse in two translations is **two separate units** with separate schedules and history.
- Changing a passage's translation creates new units with no history. The app offers to archive (not delete) the old ones.
- The user sets a **default translation** for new additions and can override it per addition.
- **Passages cannot mix translations.**

### 4.2 Supported translations (v1)

- **ESV** — fetched from the ESV API by the server (§4.3).
- **Public-domain translations** (e.g., KJV, WEB, BSB) — seeded into the database at deploy time.

### 4.3 ESV handling

- ESV text is **fetched from the ESV API by the server when needed**, and the library never stores it. Our ESV API key is held server-side. The one exception is attempt history: each ESV attempt keeps the user's transcript and the word-level comparison, including the target words, so the diff can be shown later (§8.1).
- Fetched text may be held in memory for the duration of a single request or recitation, then discarded.
- Per Crossway's terms, a single request may not exceed **500 verses or half a book**, whichever is less. Because sessions are capped at one chapter (§6.1), this is rarely hit, but the app must block creation of any ESV passage that would exceed the limit.
- Every screen displaying ESV text must show the **ESV copyright notice** and a **link to www.esv.org** (e.g., as a footer), and identify the text as ESV.
- Use must remain non-commercial.

> Note: Attempt history stores the words of each ESV attempt, which goes beyond fetch-on-demand; confirm this is permitted when re-verifying the terms. Crossway's terms also state users may not copy or download more than 500 ESV verses or more than half of any book. The fetch-on-demand approach is intended to stay within these terms; re-verify against current terms before release.

### 4.4 Adding scripture

Two batch-friendly methods:

1. **Type references** — e.g., `Rom 8:28–39; Ps 23; John 1:1–14`. Common book abbreviations are parsed. Multiple references separated by semicolons.
2. **Browse** — pick a book, then check off chapters or verse ranges.

What an addition creates:

| Addition                                     | Result                                          |
| -------------------------------------------- | ----------------------------------------------- |
| Single verse                                 | One unit, no passage                            |
| Verse range within a chapter                 | One passage                                     |
| Whole chapter                                | One passage                                     |
| Whole book                                   | One passage per chapter, grouped under the book |
| Range crossing chapters (e.g., Rom 7:24–8:2) | Split into one passage per chapter              |

### 4.5 Custom texts

**Input formats (v1):** pasted text, `.txt`, `.md`. No `.docx` or `.pdf`.

**Structure:** document → section (optional) → unit. Each unit has:

- **Prompt** (optional, shown, not graded)
- **Recitation text** (graded)

**Auto-split on import:** the app proposes units based on blank lines, numbered items, or `Q.` / `A.` patterns. The user can merge, split, and edit units before saving.

Examples:

- _Westminster Shorter Catechism:_ 107 units; prompt = question, recitation text = answer.
- _Nicene Creed:_ one unit, or split by clause, at the user's choice.

**Editing after practice:**

- Edits are allowed at any time; the unit keeps its history and schedule by default.
- Past attempts retain the text they were graded against.
- The edit screen offers **"Reset schedule"** for substantial changes; the unit then starts fresh on its next recitation.
- **Splitting or merging** units after practice creates new units with no history.

### 4.6 Organization

- **Fixed library tree:** translation → book → chapter → verses. Custom documents appear in their own section.
- **Collections:** user-created groups that can contain scripture passages, verses, and custom documents together.
- **Strictness and threshold are set per collection**, with a global default for items outside any collection.
- **Strictness conflict rule:**
    - When practicing _from a collection_, that collection's settings apply.
    - In the **due-today queue** (not tied to a collection), the **strictest** setting among the item's collections applies.

---

## 5. Grading

### 5.1 Pipeline

1. **Transcribe** the recitation with Whisper. Only the final transcript is graded.
2. **Normalize** both transcript and target.
3. **Align** transcript to target word by word, marking each word **correct**, **missing**, **substituted**, or **inserted**.
4. **Apply strictness rules** to decide which differences count as errors.
5. **Compute accuracy**, then map it to a grade.

### 5.2 Always forgiven (all strictness levels)

These are treated as transcription artifacts, not memory errors:

- Capitalization
- Punctuation
- Number forms ("twenty" vs "20")
- Homophones ("Son"/"sun", "their"/"there")

**Homophone list.** Maintained server-side and versioned with releases, not user-editable. Built in two parts:

1. **Generated:** word pairs with identical pronunciations in the CMU Pronouncing Dictionary.
2. **Curated:** manual additions for biblical names and archaic forms the dictionary misses or that Whisper commonly confuses (e.g., "Abel"/"able", "Cain"/"cane", "Mary"/"marry"/"merry"), grown from the tuning test set.

Because grades cannot be overridden, these rules carry significant weight. The spec requires a **test set of difficult KJV and ESV passages** (archaic words, proper names, homophones) to tune them.

### 5.3 Strictness levels

| Level        | Behavior                                                                                                                               | v1  |
| ------------ | -------------------------------------------------------------------------------------------------------------------------------------- | --- |
| **Verbatim** | Every word counts.                                                                                                                     | ✅  |
| **Standard** | Function words (list below) may be dropped, swapped for one another, or inserted without penalty. Contractions match their expansions. | ✅  |
| **Meaning**  | Graded as Standard first. If that fails, a paraphrase passes if every clause keeps its meaning (below). Optional; off by default.      | ✅  |

**Meaning mode.** Runs only on the final grade, never on live feedback. Each unit graded below the threshold is split into clauses at punctuation (a clause shorter than three words joins its neighbour). Each clause then either:

- is close to word perfect (at least 90% of its words right), and passes as is; or
- passes the guard checks and scores at least the translation's threshold for meaning.

The guard checks catch what a meaning model can miss: no hinted word in the clause; at least half of the unit's meaningful words said; the same negation (_not, no, never, nor, neither, none, nothing…_), said in the clause or the one next to it; and every name in the unit said. The meaning score comes from an entailment (NLI) model run locally by `meaning-service/` (sentence-transformers): the chance that either text implies the other, times the chance that neither contradicts it. It is computed after archaic English is modernized on both sides (_thou knowest_ → _you know_; list in `resources/data/archaic.php`). Moved words count where they were said (_have I not_ for _have not I_). Entailment scores land near 0 or 1, so the threshold matters little; the default is 0.85, and each translation can have its own; `php artisan meaning:calibrate` tunes them against labelled recitations.

A unit whose clauses all pass is graded **Good**, whatever its accuracy, and the accuracy still shows the wording. A unit that passed on its words with mistakes is still checked for negation: one that dropped or added a _not_ (_should perish_ for _should not perish_) is graded **Again**, and so is its passage. A passage that failed is graded Good once every unit passes in order. A skipped or out-of-order unit is never excused. If the meaning service can't be reached, the word grade stands and the results say so. The verdict, clause by clause, is stored with the attempt (§8.1).

**Standard-mode function words (fixed list):**

`a, an, the, and, but, or, so, of, that`

The list is deliberately small. Prepositions (_in, to, unto, by, with_) and pronouns are excluded because swapping them often changes meaning ("in him" vs. "to him"). The list is not user-editable in v1.

### 5.4 Self-corrections and insertions

| Case                           | Example                                            | Verbatim         | Standard                                |
| ------------------------------ | -------------------------------------------------- | ---------------- | --------------------------------------- |
| **Restart**                    | "For God so loved the… for God so loved the world" | Forgiven         | Forgiven                                |
| **Wrong word, then corrected** | "have eternal… everlasting life"                   | Error            | Correct                                 |
| **Insertion**                  | "For God so _very much_ loved the world"           | Error (per word) | Error (per word), except function words |

The aligner finds the best match to the target and ignores repeated phrases from restarts.

### 5.5 Hints

- During a recitation, a "next word" key reveals the next word. The browser requests it from the server, one word at a time.
- **Each hinted word counts as missed.**

### 5.6 Accuracy formula

```
errors   = missed + substituted + counted insertions + hinted words
accuracy = max(0, (target_words − errors) / target_words)
```

### 5.7 Threshold and grade bands

- The user sets an **accuracy threshold**. Default: **95%** for Verbatim and Standard.
- Grades are banded relative to the threshold `T`:

| Grade     | Accuracy                   |
| --------- | -------------------------- |
| **Again** | < T                        |
| **Hard**  | T to (T + (100 − T) / 2)   |
| **Good**  | above the midpoint, < 100% |
| **Easy**  | 100%                       |

Example at T = 95%: Again < 95%, Hard 95–97.5%, Good 97.5–<100%, Easy = 100%.

- **No special handling for short units.** In short verses a single error may drop the score below threshold; this is accepted.

### 5.8 Passage-level grading

When a passage is recited as a whole:

- **Each unit** in the run is graded and rescheduled individually (every recitation counts).
- **The passage** receives its own grade from overall accuracy across the run, using the same bands.
- Two passage-level error types:
    - **Skipped unit:** all of its words count as missed (for the passage, and for that unit).
    - **Units out of order:** counts against the **passage** grade only; does not affect the unit's own grade.

### 5.9 Speech recognition

- **Whisper via hosted API, using our API key.** The key never leaves the server.
- **Audio path:** the browser records with the MediaRecorder API and sends audio to a Laravel endpoint, which forwards it to Whisper and returns the result.
- **Live transcription:** words should appear as they're said, so live audio streams over the provider's realtime WebSocket rather than going through our server.
    - The browser asks our server for a stream URL. The server mints a **single-use token** with our key (it expires after 10 minutes) and returns the URL; the browser never sees the key. It asks again for each reconnect.
    - The browser streams the microphone as 16 kHz PCM and receives the words heard so far, usually within a second.
    - As words arrive, the browser sends the **text** (at most every quarter second) to a Laravel endpoint, which aligns it to the target and returns **judgments only** for the live display (§6.3). The target never leaves the server.
    - Live text comes from the browser, so it's used only for the display and the hint position, never for grading.
    - No vocabulary is sent with the stream, since the browser could read it (§12).
    - Without a provider that can stream, live feedback stays paused.
- **Final transcript:** when the recitation ends, the browser uploads the complete recording. The server transcribes it, grades it, updates schedules, and returns the results. This is the only transcript that is graded and stored.
- **Audio handling:** the server never persists audio. Any temporary file used for the API call is deleted as soon as the request completes (§8.1).
- **Vocabulary biasing:** Whisper's prompt may contain proper nouns and archaic words drawn from the target passage, **never the passage text itself** (see §12).
- **Failure handling:**
    - **Offline at start:** the Start button is disabled with a "No connection" message.
    - **Live request fails mid-recitation:** recording continues; the live display pauses with a small indicator. Live failures never affect grading.
    - **Final request fails:** the browser retries automatically (up to 3 times). It keeps the recording in memory, so if retries fail the user can press **"Try again"** to resubmit without reciting again. If the user leaves the page instead, the attempt is **discarded, not graded** and the schedule is unchanged. A transcription failure must never be scored as a memory failure.
- **Usage quota:** because we pay for transcription, each user has a **daily transcription allowance** (default 60 minutes of recorded audio, configurable server-side). Live interim requests don't count against it; only the length of recorded audio does. When the allowance is used up, Start is disabled until the next day with a clear message. The settings page shows usage for the day.
- **Rate limiting:** the transcription endpoints are rate-limited per user to prevent abuse of our key.

---

## 6. Recitation session

### 6.1 Scope

- A single session covers **at most one chapter** (or one custom-text section).
- Session types:
    - **Due run** — a group of adjacent due units in one chapter (§7.1).
    - **Passage review** — a whole passage.
    - **Free practice** — any unit, range, or passage chosen from the library.

### 6.2 Screen

- Shows the **prompt** (reference or custom prompt) for the current item.
- Does **not** show the recitation text, unless a hint is requested.
- **The reference is not recited.** Because the prompt already shows the reference, saying it aloud tests nothing; the user recites only the recitation text. If the user does say the reference, the aligner ignores it rather than counting it as an insertion. Testing recall of references (given the text, name the reference) is future work (§14).

### 6.3 Live feedback

Configurable: **on** or **off**.

**When on (judgment only — never reveals the target):**

- Correct words: normal / green.
- Wrong words: red, shown as the user said them, with **no correction**.
- Skipped words: a small gap marker (e.g., short underline), not the missing word.
- Upcoming text is never shown.
- Words may change status as the live transcript refreshes; this is expected. Only the final transcript is graded.

**When off:** a recording indicator, optionally with the raw uncolored transcript. Grading appears only on the results screen.

### 6.4 Start and end

- **Start:** button or keyboard shortcut (e.g., spacebar). Recording starts immediately; no countdown.
- **Auto-end:** once the transcript has matched the final words of the unit/passage — and only after the rest of the passage has been recited or skipped past — **2 seconds** of silence ends the recitation.
    - If auto-end proves unreliable, it may be dropped in favor of manual end only.
- **Manual end:** same button/shortcut, anytime. Unsaid text counts as skipped.
- **Stall timeout:** after **15 seconds** of silence before reaching the end, the app asks "Still going?" rather than ending. The recitation continues if the user resumes speaking or dismisses the prompt; it ends only by manual end.
- Both timings are adjustable under **Advanced settings** (auto-end 1–5 s; stall prompt 10–60 s).

### 6.5 Results screen

- Full target text with every missed, substituted, inserted, and hinted word marked.
- Accuracy score and resulting grade, per unit and (for passages) for the passage.
- Next due date.

---

## 7. Home screen and practice flow

### 7.1 Due today

- The home screen lists everything due today.
- **Due units are grouped into runs** of adjacent verses within the same chapter. E.g., if Romans 8:1–4 and 8:12 are due → two runs: "Romans 8:1–4" and "Romans 8:12."
- **Due passages** appear as separate items: "Recite all of Psalm 23."
- Each item starts with one click.
- **No lead-in verses** are added before a due verse.

### 7.2 Free practice

- Any item in the library can be practiced at any time.
- Free practice updates schedules like any other recitation.

---

## 8. History and progress

### 8.1 Recorded per attempt

- Date and time
- Unit or passage; translation
- Strictness level and threshold in effect
- Accuracy score and grade
- Final transcript
- Word-level comparison (missed, substituted, inserted, hinted)
- The target text as graded (relevant after custom-text edits). ESV attempts don't store a separate copy; their word-level comparison has what's needed to show the diff (§4.3).

**Audio is not stored.**

### 8.2 Views

**Per unit**

- Attempt history with scores
- Next due date
- **Trouble words:** words missed or substituted repeatedly across attempts (e.g., consistently saying "eternal" for "everlasting"). Priority feature.

**Per passage**

- Whole-run scores over time
- Weakest units in the passage

**Overall**

- Units memorized (defined as FSRS interval > 21 days, "mature")
- Daily streak: a day counts if the user completes **at least one graded recitation** (any type, including free practice). Clearing the due queue is not required, so a busy day with a single review doesn't break the streak.
- Reviews due over the coming week
- Practice activity calendar

---

## 9. Accounts and data

### 9.1 Accounts

- Email and password sign-in, with password reset (Laravel's standard auth). **No email verification**: a new account can practice immediately.
- **Registration is open.** Anyone can create an account; no invite is required. Transcription cost is bounded per account by the daily quota and rate limiting (§5.9); see §12 for the remaining exposure.
- Each account stores the user's **time zone**, detected from the browser on sign-up and editable in settings.
- Users can delete their account, which deletes all their data.

### 9.2 Storage

- All user data (library, collections, custom texts, schedules, attempt history, settings) lives in the server database, scoped to the account.
- Data is available on any device the user signs in from. Practicing on two devices is safe because grading and scheduling happen on the server.
- ESV text is not stored in the library (§4.3). Units reference ESV verses by translation + reference only. Attempt history keeps the transcript and word-level comparison.
- Public-domain translation text is shared reference data, seeded once and used by all users.
- **Export / import:** users can export their full library and history as a single JSON file and import it into an account. ESV units export as references only, without text. Attempt history exports with its transcripts and word-level comparisons.

### 9.3 Day boundary

- A "day" (for due dates, the due-today queue, streaks, usage quota, and the activity calendar) rolls over at **4:00 AM in the user's time zone**, so late-night practice counts toward the same day.

---

## 10. Settings

| Setting                                          | Scope                                                              | Default                                  |
| ------------------------------------------------ | ------------------------------------------------------------------ | ---------------------------------------- |
| Default translation                              | Global                                                             | —                                        |
| Strictness level (Verbatim / Standard / Meaning) | Global default; per collection; per session on the practice screen | Standard (`TEFILLIN_DEFAULT_STRICTNESS`) |
| Accuracy threshold                               | Global default; per collection                                     | 95%                                      |
| Live feedback on/off                             | Global                                                             | On                                       |
| Time zone                                        | Account                                                            | Detected from browser                    |
| Auto-end silence (advanced)                      | Global                                                             | 2 s (range 1–5 s)                        |
| Stall prompt (advanced)                          | Global                                                             | 15 s (range 10–60 s)                     |

---

## 11. Decisions log

| #   | Topic                   | Decision                                                                                                                              |
| --- | ----------------------- | ------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | Platform                | Web app: Laravel backend, React + shadcn/ui frontend; responsive; non-commercial                                                      |
| 2   | Speech                  | Whisper via hosted API, proxied through our server with our key; per-user daily quota; failed transcriptions are never graded         |
| 3   | Scheduling unit         | Hybrid: units scheduled individually; passages have own schedule                                                                      |
| 4   | Custom text structure   | Document → section → unit; prompt + recitation text; editable auto-split                                                              |
| 5   | Strictness              | Verbatim, Standard, and Meaning (local entailment check + guard checks); threshold slider; per-collection; per-session Meaning toggle |
| 6   | Grading authority       | Automatic, accuracy-only, no user override; FSRS                                                                                      |
| 7   | Grade bands             | Relative to threshold; no special case for short units                                                                                |
| 8   | Learning phase          | None; first recitation sets initial interval                                                                                          |
| 9   | Practice flow           | Due-today home screen grouped into runs; free practice; every recitation counts; no lead-in                                           |
| 10  | Passage reviews         | Own FSRS schedule; skipped/out-of-order verse handling                                                                                |
| 11  | Self-corrections        | Restarts forgiven; corrections error only in Verbatim; insertions are errors                                                          |
| 12  | Live display            | Judgment only; never reveals target                                                                                                   |
| 13  | Session control         | Start key; auto-end with manual fallback; stall prompt; hints count as missed                                                         |
| 14  | Translations            | One translation per unit; separate histories                                                                                          |
| 15  | ESV                     | Fetched server-side via API with our key; not stored in the library; attempts keep transcript and word diff                           |
| 15a | Session size            | Max one chapter per session                                                                                                           |
| 16  | History                 | Per-attempt record, no audio; trouble words                                                                                           |
| 17  | Library                 | Reference-string + browse adding; collections; strictest-wins in due queue                                                            |
| 18  | Accounts & storage      | Email/password accounts, open registration, no email verification; server database; works across devices; JSON export/import          |
| 19  | Custom text input       | Paste / .txt / .md; edits keep schedule with optional reset                                                                           |
| 20  | Reference recitation    | Not recited; aligner ignores it if spoken; reference-recall mode is future work                                                       |
| 21  | Standard function words | Fixed list: a, an, the, and, but, or, so, of, that                                                                                    |
| 22  | Homophones              | Server-maintained list: CMU-dictionary-generated + curated biblical additions                                                         |
| 23  | Timings                 | Auto-end 2 s, stall prompt 15 s; adjustable in advanced settings                                                                      |
| 24  | Streak / day            | One graded recitation counts; day rolls over at 4:00 AM in the user's time zone                                                       |
| 25  | Grading location        | Server-authoritative; target text never sent to the browser during a recitation                                                       |
| 26  | Visual design           | "Index Card": ruled memory cards marked in red pencil; handwriting only on score marks and corrections; light and dark themes         |

---

## 12. Risks

- **Unappealable transcription errors.** With no grade override, any Whisper misrecognition of a correct recitation penalizes the user. Mitigation: always-forgiven rules (§5.2) and a tuning test set.
- **Whisper biasing.** If Whisper is given a prompt for accuracy, it must contain only vocabulary (proper nouns, archaic words), **never the target passage**, or it may "hear" correct text the user didn't say.
- **Live transcription lag.** Streaming keeps live feedback within about a second of speech, but words may revise as the provider settles on them. Live recognition also has no vocabulary biasing, so names and archaic words may show as wrong live and pass on the results screen.
- **Privacy.** Recitation audio passes through our server to a third-party provider. Neither we nor the app store it, and the sign-up flow and privacy page should say so plainly.
- **API cost (ours).** Live streaming is billed by connection time, so a recitation with live feedback costs about twice one without. The browser closes the stream as soon as recording ends. Mitigated by the one-chapter session cap, per-user daily quotas, rate limiting, and the option to turn live feedback off.
- **Open registration.** Anyone can sign up, and without email verification one person can create many accounts, each with its own daily quota. Per-user quotas therefore don't cap total spend. Mitigation: monitor aggregate usage; if abuse appears, add a global daily transcription cap or reintroduce invites or email verification.
- **Key abuse.** Our Whisper and ESV keys are exposed to anyone who can reach the transcription endpoint. Mitigated by authentication, rate limiting, and quotas.
- **Browser audio differences.** MediaRecorder output formats differ by browser (notably Safari). The server must accept each format Whisper supports or transcode before sending.
- **ESV availability.** ESV practice depends on Crossway's API and terms remaining as-is.

## 13. Resolved questions

| Question                       | Resolution                                                                       | See        |
| ------------------------------ | -------------------------------------------------------------------------------- | ---------- |
| Whisper: local or API?         | Hosted API, proxied through our server with our key                              | §5.9       |
| Reciting the reference aloud?  | No; reference is shown, not recited; ignored by the aligner if spoken            | §6.2       |
| Standard-mode function words?  | Fixed list: a, an, the, and, but, or, so, of, that                               | §5.3       |
| Homophone list?                | Server-maintained: CMU-dictionary-generated + curated biblical additions         | §5.2       |
| Timing values?                 | Auto-end 2 s, stall prompt 15 s; adjustable in advanced settings                 | §6.4       |
| Streak definition?             | One graded recitation per day; day rolls over at 4:00 AM in the user's time zone | §8.2, §9.3 |
| Meaning mode?                  | Yes, optional: local entailment check per clause, with guard checks              | §5.3       |
| Invites or email verification? | Neither; registration is open and accounts are usable immediately                | §9.1, §12  |

## 14. Future work

- **Meaning mode tuning.** Grow the labelled calibration sets with real recitations (`meaning:calibrate --export`), and use the larger `cross-encoder/nli-deberta-v3-large` if accuracy falls short.
- **Reference recall.** A reverse mode: the text is shown (or partially shown) and the user names the reference.
- **Native mobile apps**, if mobile-browser recitation proves limiting.

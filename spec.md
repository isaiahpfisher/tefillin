# Tefillin — Product Specification

_Draft v2.0 · December 2, 2026_

## 1. Overview

Tefillin is a web app for memorizing Scripture and other texts by reciting them aloud. The user speaks a verse, passage, or custom text; the app transcribes the speech with Whisper, has Claude compare it to the source text and grade it, and schedules the next review using spaced repetition.

### 1.1 Goals

- Grade spoken recitation against a source text the way a teacher would: generous about transcription and wording that keeps the meaning, honest about memory mistakes.
- Schedule reviews with spaced repetition so material is reviewed on time.
- Support multiple Bible translations and user-supplied texts (catechisms, creeds, prayers).
- Track history and progress for each verse or card, and overall.

### 1.2 Non-goals (v1)

- Commercial distribution.
- Native mobile or desktop apps. The web app is responsive and works in mobile browsers, but there are no store apps. A private Raycast extension (`raycast/`) is the one exception: a second client for browsing the library and reciting, using the same API and rules.
- Offline use.

### 1.3 Platform and constraints

- **Platform:** web app. Desktop browsers are the primary target; mobile browsers are supported through a responsive layout.
- **Browsers:** current versions of Chrome, Edge, Firefox, and Safari. Recitation requires microphone access, which browsers grant only over HTTPS.
- **Accounts:** users sign in; all data is stored server-side and available on any device (§9).
- **Speech recognition:** Whisper via a hosted API, called from our server with **our** API key (§5.9). Users never supply keys.
- **Connectivity:** the app requires an internet connection.
- **Licensing:** non-commercial. ESV is used under Crossway's ESV API terms (see §4.3).

### 1.4 Architecture

| Layer         | Technology        | Responsibilities                                                                                                |
| ------------- | ----------------- | --------------------------------------------------------------------------------------------------------------- |
| Backend       | Laravel           | Auth, database, FSRS scheduling, ESV API calls, Whisper API proxy, live alignment, Claude grading, usage quotas |
| Frontend      | React             | Library, home screen, recitation session, results, history                                                      |
| UI components | shadcn/ui         | Shared component library and styling                                                                            |
| Raycast       | TypeScript, Swift | Browse the library and recite from Raycast, signed in with a token from Settings › Raycast                      |

Principles:

- **The server is authoritative for grading.** Laravel sends the final transcript and the text to Claude (§5), and records the grade and schedule. The browser never computes a grade.
- **The target text is never sent to the browser during a recitation.** The client receives only the prompt, how far through it is (§6.3), and hinted words one at a time. This keeps "never reveals the target" true at the network level, not just in the UI. Learning (§6.6) shows the text on purpose; it isn't a recitation and has no session.
- **API keys (Whisper, ESV, Claude) live only on the server.** For live feedback the browser streams to the transcription provider with a single-use token our server mints (§5.9), never the key itself.

---

## 2. Core concepts

| Term                | Definition                                                                                                                                                                  |
| ------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Unit**            | The atomic item that is graded and scheduled. A Bible verse, or one unit of a custom text (e.g., one catechism Q&A).                                                        |
| **Prompt**          | Optional text shown to the user but not graded. For scripture, the reference ("Romans 8:28"); for custom text, user-defined (e.g., a catechism question).                   |
| **Recitation text** | The text the user must recite; what gets graded.                                                                                                                            |
| **Document**        | A text in the user's library: a creed, catechism, prayer, or anything pasted in. Structured as document → section (optional) → unit, the way a book has chapters of verses. |
| **Starter text**    | A public-domain creed or catechism that can be added in one click. It's copied in as an ordinary document the user owns (§4.5).                                             |
| **Translation**     | Each scripture unit belongs to exactly one translation.                                                                                                                     |

---

## 3. Spaced repetition model

### 3.1 Scheduling

- **Every verse and card is scheduled on its own.** Each has its own FSRS schedule and statistics.
- Reciting several together (a chapter, a section, or a run of due verses) reviews each of them. There is no separate schedule for a group: v1 had passages with their own schedules, and they were removed in v2 to keep the library simple (§11).

### 3.2 Algorithm

- FSRS-6 with its default weights, using the grades **Again / Hard / Good**. **Easy is never given automatically**: FSRS treats it as a rare "this was too easy" press with a large bonus, and a perfect recitation is the normal result here, so the bonus would compound on every review.
- **Aim high, cap low.** Intervals target **95% recall** (97% at the "more often" pace, §10), and no interval is longer than **180 days**, so every verse comes back at least twice a year. A verse recited perfectly every time comes back after 1, 3, 8, 19, 43, 89 and 175 days, then every 180.
- **The first recitation of a practice day moves the schedule.** Later ones that day, including free practice, are recorded and shown as practice, but don't change it, so three tries on day one can't push a verse weeks out. FSRS's handling of early reviews applies to the first recitation of a day, even before the item is due.
- `php artisan tefillin:reschedule` re-grades past recitations under the current bands and replays them, to rebuild every schedule after these rules change.

### 3.3 Entering the schedule

- There is no learning phase in the schedule. A verse or card enters the schedule on its **first recitation**, and that first grade sets its initial interval.
- Learning a verse or card (§6.6) is practice before that first recitation. It records nothing and never schedules.

### 3.4 Grading is automatic and final

- Grades are derived **purely from the score** (§5). The user **cannot override** a grade.
- Pauses, hesitation, and timing do **not** affect the grade.

---

## 4. Library and content

### 4.1 Translations

- Each scripture unit is tied to exactly one translation.
- The same verse in two translations is **two separate units** with separate schedules and history.
- The user sets a **default translation** for new additions and can override it per addition. Until they choose one, it is ESV when ESV is available and KJV otherwise.
- A recitation never mixes translations, since it covers one chapter (§6.1).

### 4.2 Supported translations

- **KJV**: public domain, seeded into the database at deploy time. Other public-domain translations (WEB, BSB) can be added the same way.
- **ESV**: fetched from Crossway's ESV API by the server (§4.3). It's on when `ESV_API_KEY` is set, unless `ESV_ENABLED=false`. While it's off, it isn't offered and the server refuses it.

### 4.3 ESV handling

These follow Crossway's ESV API terms (api.esv.org, read December 2, 2026). Except for the notice, which custom texts marked as ESV also need (§4.5), they apply only when ESV is on (§4.2).

**Fetching and storing**

- ESV text is **fetched by the server when needed**, and the library never stores it. Our key is held server-side and never sent to the browser.
- **At most 500 verses, or half a book, per request**, whichever is less. Books of one or two chapters are exempt, as the terms allow. Text is fetched one chapter at a time, and no chapter is over half its book, so every request is within the limit; `UnitText` refuses one that isn't.
- **Rate limits** for the whole app: 60 requests a minute, 1,000 an hour, 5,000 a day. Past any of them, `HttpEsvClient` fails without sending, and the user is told to try again.
- **At most 500 verses cached.** A recitation caches its text so live feedback and hints don't refetch it, then forgets it when it ends, or after an hour. A running count across all recitations keeps the cache at 500 verses or fewer; past that, a recitation fetches its text each time instead (`SessionText`). Use an in-memory store in production (`ESV_CACHE_STORE`).
- **Attempt history** keeps the user's transcript and Claude's notes, which quote only the words that differed with a word or two around them. It keeps no copy of the text (§8.1).
- **Memory aids** (§6.6) written from ESV API text are shown and never stored. A custom text marked ESV is already stored as the user's own, so its aids are too.
- The ESV moves 16 verses to footnotes, such as Matthew 17:21, so its API has no text for them. They're left out of ESV chapters and can't be added alone.

**Showing it**

- No page shows more than one chapter of ESV text, so none passes the 500-verse or half-book display limit. (For a one-chapter book, a chapter is the whole book; we read the request exemption as covering display too.)
- Every screen that shows ESV text, including hints while reciting, has `EsvNotice`: Crossway's notice and a link to www.esv.org, with a link to the copyright page.
- ESV text is always labelled "ESV", such as "John 15:1 · ESV" or "English Standard Version (ESV)".
- The public **copyright page** (`/copyright`) has Crossway's full notice, in the version for text "marked ESV", since the app also uses the KJV.
- The words are never changed. Headings, footnotes, and verse numbers are left out, which the terms allow.

**Other terms**

- Tefillin must stay non-commercial: no charges, ads, sponsorships, or donation requests.
- The key may not be shared or published.
- Grading sends the ESV text of a recitation to Anthropic's API (§5.1). The terms don't mention processing by third parties; confirm with Crossway (licensing@crossway.org) before a public launch.

### 4.4 Adding scripture

Two batch-friendly methods:

1. **Type references**, e.g. `Rom 8:28–39; Ps 23; John 1:1–14`. As the user types, a preview card shows what would be added: its label, how many verses, and the text (up to 60 verses; ESV text is fetched for the preview, never stored). **Add and learn it now** adds it and opens learning (§6.6) for the verses not yet started, when they're in one chapter. **Add for later** adds it and goes to its chapter. One translation choice, starting from Settings, applies to the whole page. Common book abbreviations are parsed. Multiple references are separated by semicolons or commas. `John 3:16,18` adds two verses, `Ps 23, 24` adds two chapters, and a reference without a book uses the one before it (`Rom 8:28; 12:1–2`).
2. **Browse** (folded away under "Or browse by book"): pick a book, then check off chapters or verse ranges.

3. **Describe it**: if what's typed in the reference box names no book, such as "verses about the armor of God", "the love chapter" or "Romns 8", it's searched for instead. Claude suggests up to six passages, best first, each with a one-line reason. Claude returns **references only**: each is checked by the reference parser, and longer than 60 verses, overlapping one before it, or unreadable is dropped. Each passage is shown on a card with its text in the chosen translation, from our verses or the ESV API (with the notice), ticked unless it's already in the library. The user unticks any they don't want and adds the rest. A reference with a book but wrong numbers ("Romans 99") still gets the parser's error, and so does every input when Claude isn't available. Searches are cached for 7 days (references only, never text), and each user can make 20 uncached searches an hour. The instructions are in `resources/prompts/find-verses.md`.

Every addition becomes verses, filed under their translation, book, and chapter. Adding verses already in the library skips them, so adding a whole chapter fills in the rest.

### 4.5 Catechisms, creeds, and custom texts

**Starter texts:** public-domain texts that can be added in one click. Adding one copies its words into an ordinary document the user owns, so it can be edited like any other text. Adding one that's already in the library opens it instead.

| Text                          | Cards                                  |
| ----------------------------- | -------------------------------------- |
| Apostles' Creed               | 3                                      |
| Nicene Creed                  | 5, in the form Protestant churches use |
| Athanasian Creed              | 44                                     |
| Chalcedonian Definition       | 8                                      |
| Westminster Shorter Catechism | 107 questions, in sections of ten      |

- The words are in `resources/data/texts`. Its README gives their sources.
- A catechism's question is the card's prompt, so it's answered one card at a time (§6.2). A creed has no prompts and is recited straight through.

The rest of this section is about texts the user adds.

**Input formats (v1):** pasted text, `.txt`, `.md`. No `.docx` or `.pdf`.

**Verses as custom texts:** a prompt that's a reference to one verse ("Psalm 1:1") only labels the verse. It isn't a question (§6.2), so those verses are recited straight through like other scripture, and their reference is ignored if spoken. Users mark ESV text by putting "ESV" in the title. Every screen that shows it then has the notice and link (§4.3), even while ESV is off. Text the user adds is stored like any custom text.

**Structure:** document → section (optional) → unit. Each unit has:

- **Prompt** (optional, shown, not graded)
- **Recitation text** (graded)

**Auto-split on import:** the app proposes units based on blank lines, numbered items, or `Q.` / `A.` patterns. The user can merge, split, and edit units before saving.

**Sections:** Markdown headings start sections on import, except a lone `#` heading, which is the title. In the editor, before or after saving, the user can start a section at any unit, add, name, or combine sections, and move units between them. Units keep their history and schedule when they change sections. A recitation covers one section at most (§6.1).

Examples:

- _Heidelberg Catechism:_ 129 units; prompt = question, recitation text = answer.
- _A prayer:_ one unit, or split by clause, at the user's choice.

**Editing after practice:**

- Edits are allowed at any time; the unit keeps its history and schedule by default.
- Past attempts retain the text they were graded against.
- The edit screen offers **"Reset schedule"** for substantial changes; the unit then starts fresh on its next recitation.
- **Splitting or merging** units after practice creates new units with no history.

### 4.6 Organization

- **The library has two parts:** the Bible, by translation → book → chapter → verses, and texts, by document → section → cards.
- A chapter or text opens on a page listing its verses or cards, with how many are new, learning, and memorized, and what's due. From there the user recites all of it, only what's due, a few picked together, or one at a time.
- Collections were removed in v2 (§11). The threshold is the user's own (§10).

---

## 5. Grading

### 5.1 Pipeline

1. **Transcribe** the recitation with Whisper. Only the final transcript is graded.
2. **Judge** it: word for word on our server (§5.10), or for meaning with Claude (`claude-opus-5-5`, through the Anthropic API with our key). Claude gets the items recited, each with its label (a verse reference or a card's question) and its exact words, and the transcript. With cards, it gets each card's answer separately.
3. Claude returns, for each item, a **score from 0 to 100**, what was said for it, a one-line summary, and notes on each difference, as structured JSON that the app parses (`ClaudeJudge`).
4. **Deduct hints** (§5.5), then map the score to a grade (§5.7) and update the schedule.

The instructions are in `resources/prompts/judge.md`, with worked examples. They never change between requests, so they're cached. `php artisan judge:eval` runs a labelled set of recitations (`tests/Fixtures/judge/cases.json`) through Claude and checks each score falls in its expected range.

### 5.2 What never costs points

In Meaning mode (§5.10), Claude is told these cost nothing:

- Transcription slips: homophones ("Son"/"sun"), misspelled names, and words that sound alike.
- Old and modern English: "thee"/"you", "believeth"/"believes", "hath"/"has", "shew"/"show".
- Number forms, contractions, capitalization, and punctuation.
- Restarts, repeated words, and fillers ("um").
- Saying the reference, or reading a card's question aloud.
- Word order, small function words ("and", "the", "that"), synonyms, and rewording, when the meaning is the same.
- Other names for the same person or thing ("God" for "the LORD").

### 5.3 What costs points

In Meaning mode:

- An idea or detail missing: in proportion to how much of the meaning it carries. A missing clause from a medium verse: about 20 to 35.
- A specific detail made vague ("a son" for "his only begotten Son"): about 3 to 5.
- A changed meaning, such as a wrong person, number, place, or action: about 5 to 15 each.
- An added claim the text doesn't make: about 3 to 8 each.
- Reversing the meaning, such as dropping "not": 50 or less, however close the rest is.

Anchors: 100 every idea kept; 90–99 a detail blurred; 75–89 a detail or two missing or changed; 50–74 a main idea missing; below 50 mostly not known; 0 nothing said.

### 5.4 Notes

Each note has a kind (`changed`, `missed`, `added`, or `moved`), the words from the text (`reference`) with a word or two around them so they can be found (`context`), what was said, whether it cost points (`counts`), and a short explanation. The results screen places each note on the text by finding its context, then its reference (§6.5). A note that can't be placed is still listed, so no counted difference goes unseen.

If items were recited in a different order, each is graded on what was said for it, and a `moved` note that doesn't count says so.

### 5.5 Hints

- During a recitation, a "next word" key reveals the next word. The browser requests it from the server, one word at a time.
- **Each hinted word costs its share of the verse or card**: 100 ÷ its number of words. Only one hint loads at a time, so pressing twice can't cost two words.
- If live feedback isn't working, the browser sends the recording so far, so the hint starts from where the user is.

### 5.6 Failures

- If Claude can't be reached, refuses, or returns something that can't be read, nothing is graded or scheduled. The browser shows "couldn't be graded just now" and **Try again**. The transcript is kept with the session, so trying again doesn't transcribe or charge the allowance a second time.
- A refusal is retried on another model by the API (server-side fallbacks).

### 5.7 Threshold and grade bands

- The user sets a **passing score**. Default: **85%**.
- A score below the threshold `T` fails. Passing scores are graded:

| Grade     | Score       |
| --------- | ----------- |
| **Again** | < T         |
| **Hard**  | T to < 98%  |
| **Good**  | 98% or more |

Easy is never given (§3.2). A threshold of 98% or more has no Hard band. A group of verses gets an overall score on the results screen, weighted by length, but each verse is graded and scheduled on its own.

### 5.8 Following along live

The word aligner from v1 (`RecitationGrader`) no longer grades. It follows the live transcript to find how far the user has got, for the progress line, auto-end, and where a hint starts (§6.3, §6.4). It ignores restarts and a reference or question read aloud.

### 5.9 Speech recognition

- **Whisper via hosted API, using our API key.** The key never leaves the server.
- **Audio path:** the browser records with the MediaRecorder API and sends audio to a Laravel endpoint, which forwards it to Whisper and returns the result.
- **Live transcription:** words should appear as they're said, so live audio streams over the provider's realtime WebSocket rather than going through our server.
    - The browser asks our server for a stream URL. The server mints a **single-use token** with our key (it expires after 10 minutes) and returns the URL; the browser never sees the key. It asks again for each reconnect.
    - The browser streams the microphone as 16 kHz PCM and receives the words heard so far, usually within a second.
    - As words arrive, the browser sends the **text** (at most every quarter second) to a Laravel endpoint, which aligns it to the target and returns only how far through it is, for the progress line (§6.3). The target never leaves the server.
    - Live text comes from the browser, so it's used only for the display and the hint position, never for grading.
    - No vocabulary is sent with the stream, since the browser could read it (§12).
    - Without a provider that can stream, live feedback stays paused.
- **Cards (§6.2):** each answer is uploaded and transcribed while the next is being given. Its transcript is kept with the session only until everything is graded together, or the abandoned session is deleted. Nothing is graded if an answer is missing. The browser sends failed answers again at the end. Each answer counts towards the daily allowance when it's transcribed, even if the recitation is abandoned.
- **Final transcript:** otherwise, when the recitation ends, the browser uploads the complete recording. The server transcribes it, grades it, updates schedules, and returns the results. This is the only transcript that is graded and stored.
- **Audio handling:** the server never persists audio. Any temporary file used for the API call is deleted as soon as the request completes (§8.1).
- **Vocabulary biasing:** Whisper's prompt may contain proper nouns and archaic words drawn from the target passage, **never the passage text itself** (see §12).
- **Failure handling:**
    - **Microphone lost mid-recitation:** recording stops and nothing is graded. The user can start over or have what was recorded graded.
    - **Offline at start:** the Start button is disabled with a "No connection" message.
    - **Live request fails mid-recitation:** recording continues; the live display pauses with a small indicator. Live failures never affect grading.
    - **Final request fails:** the browser retries automatically (up to 3 times). It keeps the recording in memory, so if retries fail the user can press **"Try again"** to resubmit without reciting again. The browser warns before the user leaves. If they leave anyway, the attempt is **discarded, not graded** and the schedule is unchanged. A transcription failure must never be scored as a memory failure.
- **Usage quota:** because we pay for transcription, each user has a **daily transcription allowance** (default 60 minutes of recorded audio, configurable server-side). Live interim requests don't count against it, and neither does listening while learning (§6.6), which streams but records nothing. Once the allowance is used up, learning stops listening and moves on by hand. Finished recordings do, and so does audio transcribed for a hint (§5.5). Once it's used up, hints use the last known position. When the allowance is used up, Start is disabled until the next day with a clear message. The settings page shows usage for the day.
- **Rate limiting:** the transcription endpoints are rate-limited per user to prevent abuse of our key. Sign-ups are limited to 20 attempts an hour from one address (§12).

### 5.10 Grading mode

The user chooses what a recitation is compared on:

- **Word for word** (default): every word exactly as written. It's graded on our server by the word aligner (`WordForWord`), never by Claude. Each changed, missing, or added word counts against the score, including old or modern English and small words. Only capitalization, punctuation, number forms, words the transcriber can't tell apart (son/sun), restarts, and saying the reference or question aloud are let go. The score is the share of the text's words said right, less one word for each word added. The notes it writes are shaped like Claude's, so results show the same way.
- **Meaning**: every idea, in any words, graded by Claude by the rules in §5.2 and §5.3. Rewording, synonyms, word order, and other names for the same person cost nothing. A missing idea costs in proportion to how much of the meaning it carries, a changed one about 5 to 15 points, an added claim about 3 to 8, and a reversed meaning scores 50 at most.

The passing score (§5.7) sets how much has to be right in both. Each recitation is graded in the mode it started with, and the recite and results screens say which.

---

## 6. Recitation session

### 6.1 Scope

- A single session covers verses from **one chapter**, or cards from **one section** of a text.
- It can be any of them, in order: a due run (§7.1), a whole chapter or section, what's due in one, a few picked together, or one verse or card.

### 6.2 Screen

- Shows the **prompt** (reference or custom prompt) for the current item.
- **Custom texts with prompts are answered one card at a time.** Each card shows only its own prompt, and each answer is recorded and graded separately, so a wrong answer can't affect another card. Scripture, and texts with no prompts (such as a creed), are recited straight through.
    - "Next card" (or the space bar) moves on. With live feedback, finishing an answer and going quiet does too (§6.4). A new card ignores it for its first second, so a card can't be skipped by accident.
    - "I don't know" counts the card as missed, with nothing to transcribe.
    - "Stop after card N" grades only the cards already answered. The others aren't graded or rescheduled.
    - Hints never go past the current card.
- **Reading the prompt aloud isn't graded**, but it's shown as said, live and in the results, so the user can see if any of their answer was mistaken for it. This works even with a few words misheard. This applies when one custom unit or card is recited on its own. It must match the prompt more closely than the answer, so the start of an answer is never ignored.
- Does **not** show the recitation text, unless a hint is requested.
- **The reference is not recited.** Because the prompt already shows the reference, saying it aloud tests nothing; the user recites only the recitation text. If the user does say the reference, it isn't counted. Testing recall of references (given the text, name the reference) is future work (§14).

### 6.3 Live feedback

Configurable: **on** or **off**.

**When on (never reveals the target):**

- The words heard so far, as the transcriber heard them, with no marks or corrections.
- A thin progress line showing how far through the text the user is. It shows nothing of the text.
- A microphone level meter, so it's clear the app can hear.
- Upcoming text is never shown. Words may change as the live transcript refreshes; only the final transcript is graded.

**When off:** a recording indicator and timer. Grading appears only on the results screen.

### 6.4 Start and end

- **Start:** button or keyboard shortcut (e.g., spacebar). Recording starts immediately; no countdown.
- **Auto-end:** once the live transcript has reached the final words of the text, **2 seconds** of silence ends the recitation.
    - If auto-end proves unreliable, it may be dropped in favor of manual end only.
- **Manual end:** same button/shortcut, anytime. Unsaid text counts as skipped.
- **Stall timeout:** after **15 seconds** of silence before reaching the end, the app asks "Still going?" rather than ending. The recitation continues if the user resumes speaking or dismisses the prompt; it ends only by manual end.
- Both timings are adjustable under **Advanced settings** (auto-end 1–5 s; stall prompt 10–60 s).

### 6.5 Results screen

- A verdict and the score, stamped once in red or green pencil, against the score needed to pass, with the grade and **how the recitation changed the schedule**: "Back in 19 days · was 8 days", "Back tomorrow, so it sticks" after a miss, or "Practice only" when it wasn't the first recitation of the day (§3.2).
- The next step comes right under the score: the next item in today's practice (which may be a new one to learn), reciting again, learning it again after a miss, or going back.
- Claude's one-line summary for each verse or card, written in the margin in pencil.
- The text as written, with every note marked on it (`marks.ts`): changed words underlined with what was said crossed out above, missed words tinted, additions as a caret, and differences that didn't count dotted with what was said above, not crossed out. Hinted words are highlighted. The line always reads as the text.
- Verses, or a creed's parts, are shown as one text on one card, numbered. Cards are shown one per card, with their question.
- **What the user said, always and in full**, with the parts that cost points marked.
- Each note listed with the words around it, what was said, and Claude's explanation, those that cost points first.
- With several cards, one card at a time under tabs that show each one's score. With several verses, tabs switch each verse's grade, schedule and notes.
- If the user stopped early, how many cards weren't graded.

### 6.6 Learning

Before a verse or card is recited, it can be learned. Learning shows the text, listens, and fades the words, so the first recitation isn't a cold test.

- **Where:** "Learn" on each new verse or card in a chapter or text ("Learn again" in its menu once started), "Learn these" for picked ones, "Learn the next new one" at the top, new items in today's practice (§7.1), and "Add and learn it now" (§4.4). Its scope is the same as a recitation's: one chapter, or one section.
- **Rounds:** each verse or card is said aloud five times, one at a time:
    1. Every word shown.
    2. A third of the words blanked, the longer, less common words first.
    3. Two thirds blanked, including all of round 2's.
    4. Only first letters, as with First letters in the library.
    5. Nothing but the reference or question.
- **Ink:** words not yet said are muted. As the live transcript reaches each word, it's inked in, and in round 5 it appears. Following along is done in the browser and is forgiving: a near miss counts, and words that match nothing nearby (fillers, a restart, the reference) are passed over. A round ends when its last word is reached, or by hand with the space bar or **Next round**.
- **Next word:** H or **Next word** reveals the next word with a highlight. It's free, since learning isn't graded.
- **Memory aid:** Claude writes a short aid for each verse or card: its **shape** (how it's built), a **picture** to hold onto, and the words to **watch** for. It quotes only the text's own words and doesn't explain or teach. Aids load after the page, are kept for next time while the text is unchanged, and are written for at most 12 verses or cards at once. Learning works without one if Claude is unavailable. The instructions are in `resources/prompts/memory-aid.md`.
- **Afterwards:** **Recite it for real** opens the recitation, ready to start. That first graded recitation puts it on the schedule (§3.3). **Skip to reciting** is there throughout.
- **Nothing is recorded:** no session, attempt, or review is made, and no audio is uploaded. Without live listening (no microphone, the allowance used up, or a transcriber that can't stream), learning goes on by hand.

---

## 7. Home screen and practice flow

### 7.1 Due today

- The home screen is **today's practice**: one numbered list of reviews, then new verses or cards to learn, behind one **Start today's practice** button. Steps in a row from the same chapter or text share one heading, and each says exactly what it covers ("Cards 1–4", "Romans 8:1–4", or a card's question). It also shows the streak, how much is memorized, and today's average score.
- **New items:** up to the user's **new a day** (default 1, 0–5, §10) not yet started, oldest added first, then in reading order. A new item recited for the first time today uses one up. Each is learned, then recited. When the day's new items are done, a "Learn one more" offer shows the next one.
- **A backlog doesn't flood the day.** At most **30** reviews are listed, the ones most likely forgotten (lowest FSRS retrievability) first, still shown in reading order, with "N more tomorrow" for the rest.
- When everything is done, it says so, with a summary of the day.
- **Due verses and cards are grouped into runs** of adjacent ones within the same chapter or section. E.g., if Romans 8:1–4 and 8:12 are due → two runs: "Romans 8:1–4" and "Romans 8:12."
- Each item starts with one click.
- **No lead-in verses** are added before a due verse.
- With an empty library, it offers a few verses and the Apostles' Creed to add in one click.

### 7.2 Free practice

- Any item in the library can be practiced at any time.
- Free practice updates schedules like any other recitation.

---

## 8. History and progress

### 8.1 Recorded per attempt

- Date and time
- Verse or card; translation
- Threshold in effect
- Score and grade
- Final transcript (the part Claude assigned to this verse or card)
- Claude's summary and notes, and the hinted words
- The target text as graded (relevant after custom-text edits). ESV attempts don't store a copy; their notes quote only the words that differed (§4.3).

**Audio is not stored.**

### 8.2 Views

**Per unit**

- Attempt history with scores, with same-day repeats marked as practice
- Next due date, in words ("back in 3 weeks")
- **Gaps between reviews**, as bars, so the growing intervals can be seen, with a slip or a miss marked where it shortened the next one
- **Trouble words:** words missed or changed in counted notes, repeatedly across attempts (e.g., consistently saying "eternal" for "everlasting").

**Overall**

- **Words memorized**, the headline: the words in every memorized verse or card (FSRS interval > 21 days, "mature"), with how many are memorized, practicing, and new. ("Practicing" is FSRS's learning state; on screen, learning is §6.6.)
- Daily streak, with the longest ever and the last seven days. A day counts if the user completes **at least one graded recitation** (any type, including free practice). Clearing the due queue is not required, so a busy day with a single review doesn't break the streak.
- Reviews due over the coming week.
- **Milestones**: first recitation, a perfect score, first memorized, 7- and 30-day streaks, 100 and 1,000 words, ten memorized, and a whole chapter or text. Each shows its progress until it's earned.
- **Memory box**: every chapter and text as a row of squares, one per verse or card, as new, learning, or memorized. What's started comes first.
- The average score each week for 12 weeks, the verses that have improved most, and words that keep going wrong across the library in the last 90 days.
- A 12-week practice calendar.

---

## 9. Accounts and data

### 9.1 Accounts

- Email and password sign-in, with password reset (Laravel's standard auth). **No email verification**: a new account can practice immediately.
- **Registration is open.** Anyone can create an account; no invite is required. Transcription cost is bounded per account by the daily quota and rate limiting (§5.9); see §12 for the remaining exposure.
- Each account stores the user's **time zone**, detected from the browser on sign-up and editable in settings.
- Users can delete their account, which deletes all their data.

### 9.2 Storage

- All user data (library, custom texts, schedules, attempt history, settings) lives in the server database, scoped to the account.
- Data is available on any device the user signs in from. Practicing on two devices is safe because grading and scheduling happen on the server.
- ESV text is not stored in the library (§4.3). Units reference ESV verses by translation + reference only. Attempt history keeps the transcript and Claude's notes.
- Public-domain translation text is shared reference data, seeded once and used by all users.
- **Export / import:** users can export their full library and history as a single JSON file and import it into an account. ESV units export as references only, without text. Attempt history exports with its transcripts and notes.

### 9.3 Day boundary

- A "day" (for due dates, the due-today queue, streaks, usage quota, and the activity calendar) rolls over at **4:00 AM in the user's time zone**, so late-night practice counts toward the same day.

---

## 10. Settings

| Setting                     | Scope   | Default                                    |
| --------------------------- | ------- | ------------------------------------------ |
| Default translation         | Global  | —                                          |
| Grading mode                | Global  | Word for word                              |
| Passing score               | Global  | 85%                                        |
| Live feedback on/off        | Global  | On                                         |
| New a day                   | Global  | 1 (range 0–5)                              |
| Review pace                 | Global  | Standard (95% recall; "more often" is 97%) |
| Time zone                   | Account | Detected from browser                      |
| Auto-end silence (advanced) | Global  | 2 s (range 1–5 s)                          |
| Stall prompt (advanced)     | Global  | 15 s (range 10–60 s)                       |

---

## 11. Decisions log

| #   | Topic                 | Decision                                                                                                                                  |
| --- | --------------------- | ----------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | Platform              | Web app: Laravel backend, React + shadcn/ui frontend; responsive; non-commercial                                                          |
| 2   | Speech                | Whisper via hosted API, proxied through our server with our key; per-user daily quota; failed transcriptions are never graded             |
| 3   | Scheduling unit       | Each verse or card on its own (v2: passage schedules removed)                                                                             |
| 4   | Custom text structure | Document → section → unit; prompt + recitation text; editable auto-split                                                                  |
| 5   | Grading               | v2: Word for word is graded on our server, word by word; Meaning is graded by Claude, 0–100 with notes. The passing score sets how strict |
| 6   | Grading authority     | Automatic, from the score, no user override; FSRS                                                                                         |
| 7   | Grade bands           | Threshold (default 85%) sets pass or fail; v3: Hard below 98%, Good from 98%, Easy never given; 95% recall target, 180-day cap            |
| 8   | Learning phase        | None in the schedule; first recitation sets initial interval. v2: learning (§6.6) is unscheduled practice before it                       |
| 9   | Practice flow         | v3: Today is one plan of reviews (30 at most) then new items to learn; runs; only a day's first recitation schedules; no lead-in          |
| 10  | Passage reviews       | v2: removed. Groups of verses are recited together but each is graded and scheduled alone                                                 |
| 11  | Self-corrections      | Restarts and fillers never cost points; added words do only if they add meaning                                                           |
| 12  | Live display          | What was heard, a progress line, and a mic meter; never reveals target                                                                    |
| 13  | Session control       | Start key; auto-end with manual fallback; stall prompt; each hint costs its word's share                                                  |
| 14  | Translations          | One translation per unit; separate histories                                                                                              |
| 15  | ESV                   | Fetched server-side via API with our key; not stored in the library; attempts keep transcript and notes                                   |
| 15a | Session size          | Max one chapter per session                                                                                                               |
| 16  | History               | Per-attempt record, no audio; trouble words                                                                                               |
| 17  | Library               | Bible chapters and texts only; reference or browse adding; starter creeds and catechisms; v2: collections removed                         |
| 18  | Accounts & storage    | Email/password accounts, open registration, no email verification; server database; works across devices; JSON export/import              |
| 19  | Custom text input     | Paste / .txt / .md; edits keep schedule with optional reset                                                                               |
| 20  | Reference recitation  | Not recited; not counted if spoken; reference-recall mode is future work                                                                  |
| 21  | Forgiven differences  | v2: described to Claude in the grading prompt (§5.2) rather than kept as word lists                                                       |
| 23  | Timings               | Auto-end 2 s, stall prompt 15 s; adjustable in advanced settings                                                                          |
| 24  | Streak / day          | One graded recitation counts; day rolls over at 4:00 AM in the user's time zone                                                           |
| 25  | Grading location      | Server-authoritative; target text never sent to the browser during a recitation                                                           |
| 26  | Visual design         | "Index Card": ruled memory cards marked in red pencil; handwriting only on score marks and corrections; light and dark themes             |

---

## 12. Risks

- **Unappealable transcription errors.** With no grade override, any Whisper misrecognition of a correct recitation penalizes the user. Mitigation: Claude is told to treat transcription slips as correct (§5.2), checked by `judge:eval`.
- **Grading by a language model.** Scores can vary slightly between runs, and Claude can be unavailable. Mitigation: written anchors and worked examples in the prompt, an eval set with expected ranges, and failures that grade nothing and can be retried (§5.6). Claude sees the transcript and the text, never audio (privacy page).
- **Suggested references.** Claude can suggest a wrong verse number or a passage that doesn't fit. Mitigation: the parser rejects references that don't exist, and the user sees each passage's real text before adding it (§4.4).
- **Whisper biasing.** If Whisper is given a prompt for accuracy, it must contain only vocabulary (proper nouns, archaic words), **never the target passage**, or it may "hear" correct text the user didn't say.
- **Live transcription lag.** Streaming keeps live feedback within about a second of speech, but words may revise as the provider settles on them. Live recognition also has no vocabulary biasing, so names and archaic words may show as wrong live and pass on the results screen.
- **Privacy.** Recitation audio passes through our server to a third-party provider. The app doesn't store it, and the sign-up flow and privacy page say so plainly. The provider may keep its own copy (WhisperAI does), so neither may promise that recordings are never stored.
- **API cost (ours).** Each recitation is one Claude request; the instructions are cached, and effort is set low (`CLAUDE_EFFORT`). Live streaming is billed by connection time, so a recitation with live feedback costs about twice one without. The browser closes the stream as soon as recording ends. Mitigated by the one-chapter session cap, per-user daily quotas, rate limiting, and the option to turn live feedback off. Learning also streams, without a quota charge (§6.6), and its memory aids are one Claude request per new verse or card, stored after that.
- **Open registration.** Anyone can sign up, and without email verification one person can create many accounts, each with its own daily quota. Per-user quotas therefore don't cap total spend. Mitigation: monitor aggregate usage; if abuse appears, add a global daily transcription cap or reintroduce invites or email verification.
- **Key abuse.** Our Whisper and ESV keys are exposed to anyone who can reach the transcription endpoint. Mitigated by authentication, rate limiting, and quotas.
- **Browser audio differences.** MediaRecorder output formats differ by browser (notably Safari). The server must accept each format Whisper supports or transcode before sending.
- **ESV availability.** ESV practice depends on Crossway's API and terms remaining as-is. Crossway can revoke a key at any time, and licenses beyond its guidelines only to organizations.

## 13. Resolved questions

| Question                       | Resolution                                                        | See       |
| ------------------------------ | ----------------------------------------------------------------- | --------- |
| Whisper: local or API?         | Hosted API, proxied through our server with our key               | §5.9      |
| Reciting the reference aloud?  | No; reference is shown, not recited; not counted if spoken        | §6.2      |
| Grading?                       | Claude scores each recitation from rules and worked examples (v2) | §5        |
| Invites or email verification? | Neither; registration is open and accounts are usable immediately | §9.1, §12 |

## 14. Future work

- **Grading tuning.** Grow `tests/Fixtures/judge/cases.json` with real recitations, and adjust the prompt against `judge:eval`.
- **Reference recall.** A reverse mode: the text is shown (or partially shown) and the user names the reference.
- **Native mobile apps**, if mobile-browser recitation proves limiting.

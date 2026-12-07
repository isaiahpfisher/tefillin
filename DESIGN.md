# Tefillin Design System: Index Card

Tefillin looks like a box of memory cards marked up in red pencil. It should feel friendly, hands-on, and careful about every word, like studying with a teacher who pays attention.

Everyday screens stay plain and readable. The personality belongs on scripture cards and grading marks.

**Where it lives:**

- Tokens and mark styles: `resources/css/app.css`
- Fonts: `vite.config.ts`
- Components: `resources/js/components/index-card.tsx` and `grade-badge.tsx`
- Reference page: `resources/js/pages/welcome.tsx`

## Rules

1. **Use tokens, never literal colors.** No `text-red-600`, `bg-neutral-100`, `text-white`, or hex values in components. If no token fits, add one to both `:root` and `.dark`.
2. **Design both themes.** Every screen must work in light and dark. Check both before calling UI done.
3. **Keep the handwriting rare.** The pencil font is only for scores, corrections (including the margin note on results), and step numbers, such as the round number while learning. Never use it for body text, labels, buttons, navigation, or what the user said.
4. **Keep corners square.** Radius tokens all resolve to about 3px. Only circular things, like avatars and status dots, use `rounded-full`.
5. **Save shadows for cards.** Shadows mark physical objects, such as a card on a desk. Other surfaces separate with a border or tone.
6. **Never rely on color alone.** Grades always show their name. Word marks also use an underline, strike, caret, or gap.
7. **Never reveal the target during a recitation.** Show only what the user has said, plus hinted words (spec §1.4, §6.3). This is a product rule as well as a visual one. Learning (spec §6.6) is not a recitation: it shows the text and fades it.

## Color

| Token                                    | Use                                                                                            |
| ---------------------------------------- | ---------------------------------------------------------------------------------------------- |
| `background`                             | The desk: cool blue-white in light, slate in dark                                              |
| `card`, `popover`                        | Paper                                                                                          |
| `foreground`                             | Navy ink                                                                                       |
| `muted`, `muted-foreground`              | Quiet surfaces and secondary text                                                              |
| `primary`                                | Ballpoint blue, for the main action on a screen                                                |
| `accent`                                 | Hover and selected backgrounds on menus and ghost buttons                                      |
| `border`, `input`, `ring`                | Lines, field borders, and focus rings                                                          |
| `destructive`                            | Destructive button fill                                                                        |
| `destructive-foreground`                 | Error text and destructive warnings                                                            |
| `rule`                                   | Pale ruled lines on a card                                                                     |
| `word-wrong`                             | Red pencil: wrong words, card header rules, failing scores. Never for due items or other tasks |
| `hint`, `hint-foreground`                | Highlighter yellow behind a hinted word                                                        |
| `grade-again`, `-hard`, `-good`, `-easy` | Grade text and badge outlines                                                                  |

`accent` is deliberately not the highlighter. shadcn uses it for every hover state, so yellow is kept in `hint`.

Due is a task, not a warning: due chips and counts are `primary` (ballpoint blue), never red. Use `text-grade-easy` for success messages. Use `text-grade-hard` for caution, such as the fake service badges.

## Type

| Role      | Class            | Face            | Use                                                                                                                  |
| --------- | ---------------- | --------------- | -------------------------------------------------------------------------------------------------------------------- |
| Display   | `font-display`   | Young Serif     | Page and section headings, the wordmark                                                                              |
| Scripture | `font-scripture` | Literata        | Text being memorized, prompts, sample passages                                                                       |
| Interface | `font-sans`      | Instrument Sans | Everything else                                                                                                      |
| Reference | `font-reference` | Courier Prime   | Typed references, such as `Psalm 119:11 · KJV`, and only those: not dates, subtitles, placeholders, or verse numbers |
| Pencil    | `font-pencil`    | Kalam           | Scores, corrections, and step numbers only                                                                           |

Young Serif has one weight, so don't add `font-bold` or `font-semibold` to it. Use it for headings of `text-2xl` and up. Small headings, such as card titles, use Instrument Sans at `font-semibold`.

Use `text-pretty` on headings, not `text-balance`, which splits a long heading into two half-width lines. Text, bars, and notices fill the space they're given: don't cap them narrower than their card or column with `max-w-prose`, `max-w-md`, or a fixed width. If a line would be too long, narrow the container instead.

## Recitation marks

**The card shows what the user said, marked up in red pencil.** It reads like a recitation a teacher has corrected: where it matched, the text's own words; where it didn't, what was said, struck through, with the right words written in. Never strike through the text itself.

**Two hands.** The user's words and the grader's marks never share a look, so it's always clear who wrote what:

- **What the user said is in their own ink:** the scripture face in `foreground` (muted when it didn't count), upright, never pencil or `word-wrong`. Use `Said` for it outside the card.
- **The grader writes in red pencil:** the stroke through what was said, carets, the right words (`font-pencil`, `word-wrong`), scores, and margin notes.

The stroke is drawn by `del.said` rather than `line-through`, which Literata sets too high to cross small words.

Claude returns notes, not word marks. `toMarks` in `resources/js/lib/marks.ts` places each note on the text by finding its `context`, then its `reference` inside it, and `ResultWords` draws each mark:

| Note or state               | While reciting                 | On the results screen                                                                              |
| --------------------------- | ------------------------------ | -------------------------------------------------------------------------------------------------- |
| Correct                     | The words heard, unmarked      | The text's words, plain                                                                            |
| `changed`, counts           | —                              | `WordChanged`: what was said, struck through, with the text's words above in red pencil            |
| `missed`, counts            | —                              | `WordMissed`: a red caret where the words belong, with them above in red pencil                    |
| `added`, counts             | —                              | `WordAdded`: what was said, struck through                                                         |
| Any note that doesn't count | —                              | `WordAllowed`: what was said, muted with a dotted underline, the text's words above in grey pencil |
| `moved`                     | —                              | Not marked on the text; listed in `Notes`                                                          |
| Hinted                      | `bg-hint text-hint-foreground` | `bg-hint text-hint-foreground`                                                                     |

- While reciting, show only the words heard, a progress line, and the mic level. Nothing is marked until Claude has graded it.
- **Corrections above the line take no room on it**, so the line keeps its spacing. Past three words, a correction is written inline after the stroke or caret instead, so it can wrap.
- **`Notes` lists only what the card can't show** (`toList`): notes said out of order, notes that couldn't be placed on the text, and explanations that add to the mark, such as Claude's when grading for meaning. Word for word's notes ("Not said") only name the mark, so they're left out. No counted difference goes unseen; `marks.test.ts` checks this.
- `WhatYouSaid` (the transcript) is shown only when the text couldn't be loaded, since the card is what was said.
- Show `MarkKey` with any marked text. It says what each mark means and how many there are.
- Show `ScoreBar` when the verdict depends on the passing score.
- Claude's summary for a verse or card goes in a `MarginNote`: pencil, green when it passed and red when it didn't.
- Marks with corrections above them need taller lines: use `marked` on `IndexCard`, or `ruled-lines-marked` with `text-xl/[3.25rem]`.
- Marks include screen-reader text, such as "(you said my) (should be mine)". Keep it when changing them.
- Scores are green when they pass and red when they don't. The grade is always named nearby.

**In Raycast** (`raycast/src/lib/markdown.ts`), the same rules apply in markdown: the text is what was said; a word said instead is crossed out with the right one after it in bold; missed words are a caret and the words in bold; an addition is crossed out; a hinted word is in code style; a word fine as said is followed by the text's words in italics. The key and the notes the text can't show are listed below, and grades are always named.

The marks are in `resources/js/components/index-card.tsx`, `recitation-words.tsx`, and `result-feedback.tsx`. The score stamp and its count-up are on the results page, with the `.stamp` and `.score-fill` animations in `app.css`; both are skipped with reduced motion.

## Components

- **`IndexCard`**: use it for a passage being shown or graded. It has a reference on a red header rule, an optional `prompt` (a question to answer), an optional pencil score, ruled text, and an optional footer. Don't use it for settings, lists, or other general containers, which use shadcn's `Card`.
- **Cards with prompts**: show one at a time, with its question on the card and "Card 2 of 3" above it. Never list the questions together while reciting. Call them cards, as a prompt isn't always a question.
- **`DividerCard`**: a card with a typed tab on top, for grouping things the way a card file does, such as translations in the library. Leave 1.75rem of space above it for the tab.
- **One action per row, one primary per page.** A row shows one status chip (`DueLabel`) and at most one button, by status: Learn when new, Recite when due, nothing while it rests. Everything else goes in its ⋯ menu (`ItemActions`). A page has one filled button.
- **`UnitList`**: the verses of a chapter or the cards of a text, with `ListToolbar` above: "Select…" shows checkboxes and a bar for "Learn these" / "Recite these", and "First letters" hides the text for self-testing. The chip, button and ⋯ sit in fixed columns so rows line up.
- **`ReciteHeader`**: the top of a chapter or text page: the way back with the page's ⋯ beside it, title, progress, then one primary ("Review N due", else "Learn the next new one", else "Recite all") and the rest quieter.
- **Sections** of a long text are one line each (title · progress, a chevron, one ghost action from `SectionAction`). Only those in progress open; a run of sections not started folds into "N more sections, all new".
- **`DueLabel`**: when something comes back, in the same relative words everywhere ("Due today", "Tomorrow", "In 3 weeks"), from `whenDue` in `lib/dates.ts`, with the date on hover.
- **`MemoryBar`**: how much of a chapter or text is memorized and practicing (hatched). Always pair it with `progressText`, since the bar is color only. Say "practicing", not "learning", which is the Learn mode.
- **Focus screens** (Recite and Learn) use `FocusLayout`: no app header, just a `FocusBar` with Close, `StepDots` for progress ("Round 2 of 5", the number in pencil), and a quiet detail. `KeyHints` under the controls name the keys.
- **Learning** (`pages/learn/learn.tsx`): one verse or card at a time on an `IndexCard`. Before listening starts, every word is in full ink. Then words not yet said are `text-muted-foreground`; said words are inked in `text-foreground`; blanks are a bottom border sized to the word in `ch`, with screen-reader text; a revealed word uses `bg-hint`. The fading is in `lib/fade.ts` and the following along in `lib/follow-along.ts`.
- **`EsvNotice`**: the Crossway notice and esv.org link. Put it on any screen showing ESV text.
- **`GradeBadge`**: the only way to show a grade. Takes `again`, `hard`, `good`, or `easy`, as the API returns them.
- **`ruled-lines`**: set the matching line height with `text-xl/[2.7rem]`. A size utility without it overrides the line height and the text drifts off the lines.
- **`Heading`**: use it for page headings in the app. It's the page's `h1` and already applies the display face. Every page needs exactly one `h1`. Use `variant="small"` for a section.
- **Form errors**: spread `errorProps(id, message)` on the field and give its `InputError` the id `` `${id}-error` ``, so screen readers read them together.
- **Repeated links**: give links like "Recite" an `aria-label` that says what they're for.
- **shadcn/ui**: use it for forms, dialogs, menus, and other standard controls. It picks up the theme from tokens, so don't restyle components page by page.

A slight rotation is fine for a hero or decorative card, up to about 3°. Keep working cards straight, including the one on the recitation and results screens.

## Layout

Navigation is a slim top bar, with no sidebar. The app has only a few destinations, and recitation needs the screen clear, so Recite and Learn drop the bar for their own `FocusBar`. The bar and page content share one column, up to `max-w-4xl`, so edges line up. Pages add their own padding with `p-4 sm:p-6`.

Add a link to `navItems` in `resources/js/components/app-header.tsx` only for a top-level destination. Everything else belongs on the page it relates to.

## Writing

Write from the user's side, in short, plain sentences. Name things as people know them: card, verse, passage, review, recitation. Avoid system terms like "unit" and "FSRS" on screen. Buttons say what happens ("Start your first card"). Errors say what went wrong and what to do next.

Sample scripture must be real, and use KJV in marketing and examples. Any screen showing ESV text must include the copyright notice and a link to esv.org (spec §4.3).

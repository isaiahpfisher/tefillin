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
3. **Keep the handwriting rare.** The pencil font is only for scores, corrections, and step numbers. Never use it for body text, labels, buttons, or navigation.
4. **Keep corners square.** Radius tokens all resolve to about 3px. Only circular things, like avatars and status dots, use `rounded-full`.
5. **Save shadows for cards.** Shadows mark physical objects, such as a card on a desk. Other surfaces separate with a border or tone.
6. **Never rely on color alone.** Grades always show their name. Word marks also use a strike, circle, or gap.
7. **Never reveal the target during a recitation.** Show only what the user has said, plus hinted words (spec §1.4, §6.3). This is a product rule as well as a visual one.

## Color

| Token                                    | Use                                                       |
| ---------------------------------------- | --------------------------------------------------------- |
| `background`                             | The desk: cool blue-white in light, slate in dark         |
| `card`, `popover`                        | Paper                                                     |
| `foreground`                             | Navy ink                                                  |
| `muted`, `muted-foreground`              | Quiet surfaces and secondary text                         |
| `primary`                                | Ballpoint blue, for the main action on a screen           |
| `accent`                                 | Hover and selected backgrounds on menus and ghost buttons |
| `border`, `input`, `ring`                | Lines, field borders, and focus rings                     |
| `destructive`                            | Destructive button fill                                   |
| `destructive-foreground`                 | Error text and destructive warnings                       |
| `rule`                                   | Pale ruled lines on a card                                |
| `word-wrong`                             | Red pencil: wrong words, card header rules, and scores    |
| `word-skipped`                           | The gap marker for a skipped word                         |
| `hint`, `hint-foreground`                | Highlighter yellow behind a hinted word                   |
| `grade-again`, `-hard`, `-good`, `-easy` | Grade text and badge outlines                             |

`accent` is deliberately not the highlighter. shadcn uses it for every hover state, so yellow is kept in `hint`.

Use `text-grade-easy` for success messages. Use `text-grade-hard` for caution, such as the fake service badges.

## Type

| Role      | Class            | Face            | Use                                            |
| --------- | ---------------- | --------------- | ---------------------------------------------- |
| Display   | `font-display`   | Young Serif     | Page and section headings, the wordmark        |
| Scripture | `font-scripture` | Literata        | Text being memorized, prompts, sample passages |
| Interface | `font-sans`      | Instrument Sans | Everything else                                |
| Reference | `font-reference` | Courier Prime   | Typed references, such as `Psalm 119:11 · KJV` |
| Pencil    | `font-pencil`    | Kalam           | Scores, corrections, and step numbers only     |

Young Serif has one weight, so don't add `font-bold` or `font-semibold` to it. Use it for headings of `text-2xl` and up. Small headings, such as card titles, use Instrument Sans at `font-semibold`.

Use `text-balance` on large headings, and keep running text under about 65 characters wide.

## Recitation marks

| State             | While reciting                 | On the results screen                                               |
| ----------------- | ------------------------------ | ------------------------------------------------------------------- |
| Correct           | Plain text                     | Plain text                                                          |
| Wrong or swapped  | `text-word-wrong`, as said     | `WordSwapped`: struck, with the said word above                     |
| Skipped or missed | A short `word-skipped` gap     | `WordMissed`: circled, or one squiggle under three or more in a row |
| Inserted          | `text-word-wrong`, as said     | Pencil font in `word-wrong`                                         |
| Hinted            | `bg-hint text-hint-foreground` | `bg-hint text-hint-foreground`                                      |

The live marks are in `resources/js/components/recitation-words.tsx`, along with the results marks.

## Components

- **`IndexCard`**: use it for a passage being shown or graded. It has a reference on a red header rule, an optional pencil score, ruled text, and an optional footer. Don't use it for settings, lists, or other general containers, which use shadcn's `Card`.
- **`DividerCard`**: a card with a typed tab on top, for grouping things the way a card file does, such as translations in the library. Leave 1.75rem of space above it for the tab.
- **`GradeBadge`**: the only way to show a grade. Takes `again`, `hard`, `good`, or `easy`, as the API returns them.
- **`ruled-lines`**: set the matching line height with `text-xl/[2.7rem]`. A size utility without it overrides the line height and the text drifts off the lines.
- **`Heading`**: use it for page headings in the app. It already applies the display face.
- **shadcn/ui**: use it for forms, dialogs, menus, and other standard controls. It picks up the theme from tokens, so don't restyle components page by page.

A slight rotation is fine for a hero or decorative card, up to about 3°. Keep working cards straight, including the one on the recitation and results screens.

## Layout

Navigation is a slim top bar, with no sidebar. The app has only a few destinations, and recitation needs the screen clear. The bar and page content share one column, up to `max-w-4xl`, so edges line up. Pages add their own padding with `p-4 sm:p-6`.

Add a link to `navItems` in `resources/js/components/app-header.tsx` only for a top-level destination. Everything else belongs on the page it relates to.

## Writing

Write from the user's side, in short, plain sentences. Name things as people know them: card, verse, passage, review, recitation. Avoid system terms like "unit" and "FSRS" on screen. Buttons say what happens ("Start your first card"). Errors say what went wrong and what to do next.

Sample scripture must be real, and use KJV in marketing and examples. Any screen showing ESV text must include the copyright notice and a link to esv.org (spec §4.3).

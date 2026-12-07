/** One difference Claude found, as the API returns it. */
export type Note = {
    kind: 'changed' | 'missed' | 'added' | 'moved';
    /** The words from the text. For `added`, the word just before the addition, or "". */
    reference: string;
    /** `reference` with a word or two either side, so it can be found. */
    context: string;
    said: string;
    /** Whether it took points off. */
    counts: boolean;
    note: string;
};

export type MarkKind =
    | 'text'
    | 'missed'
    | 'changed'
    | 'added'
    | 'hinted'
    // A difference that wasn't counted, such as modern English or a homophone.
    | 'allowed';

export type Mark = {
    kind: MarkKind;
    /** The words as written. Empty for something added. */
    text: string;
    /** What was said there, if anything. */
    said: string | null;
    note: string | null;
};

type Span = {
    start: number;
    end: number;
    kind: Exclude<MarkKind, 'text'>;
    said: string | null;
    note: string | null;
};

/**
 * Puts Claude's notes on the text, so the card reads as the text with the
 * differences marked. Hinted words are highlighted. A note that can't be found
 * in the text is returned in `unplaced`, to be listed instead: every note that
 * counts must be visible somewhere.
 */
export function toMarks(
    text: string,
    notes: Note[],
    hinted: string[] = [],
): { marks: Mark[]; unplaced: Note[] } {
    const spans: Span[] = [];
    const unplaced: Note[] = [];

    for (const note of notes) {
        if (note.kind === 'moved') {
            // Graded where it belongs, so the text has nothing to mark.
            continue;
        }

        const found = locate(text, note);

        if (found === null) {
            unplaced.push(note);

            continue;
        }

        const span: Span = {
            ...found,
            kind: !note.counts
                ? 'allowed'
                : note.kind === 'missed'
                  ? 'missed'
                  : note.kind,
            said: note.kind === 'missed' ? null : note.said || null,
            note: note.note || null,
        };

        if (spans.some((other) => overlaps(other, span))) {
            unplaced.push(note);
        } else {
            spans.push(span);
        }
    }

    // Hints go on the first free copy of each word, in order.
    let from = 0;

    for (const word of hinted) {
        const found = findWord(text, word, from);

        if (found === null) {
            continue;
        }

        from = found.end;

        const span: Span = {
            ...found,
            kind: 'hinted',
            said: null,
            note: null,
        };

        if (!spans.some((other) => overlaps(other, span))) {
            spans.push(span);
        }
    }

    spans.sort((a, b) => a.start - b.start || a.end - b.end);

    const marks: Mark[] = [];
    let at = 0;

    for (const span of spans) {
        if (span.start > at) {
            marks.push(plain(text.slice(at, span.start)));
        }

        marks.push({
            kind: span.kind,
            text: text.slice(span.start, span.end),
            said: span.said,
            note: span.note,
        });
        at = Math.max(at, span.end);
    }

    if (at < text.length) {
        marks.push(plain(text.slice(at)));
    }

    return { marks: joinHints(marks), unplaced };
}

function plain(text: string): Mark {
    return { kind: 'text', text, said: null, note: null };
}

// Hinted words in a row read as one highlight.
function joinHints(marks: Mark[]): Mark[] {
    const joined: Mark[] = [];

    for (const mark of marks) {
        const previous = joined[joined.length - 1];
        const last = joined[joined.length - 2];

        if (
            mark.kind === 'hinted' &&
            previous?.kind === 'text' &&
            previous.text.trim() === '' &&
            last?.kind === 'hinted'
        ) {
            last.text += previous.text + mark.text;
            joined.pop();
        } else {
            joined.push({ ...mark });
        }
    }

    return joined;
}

function overlaps(a: Span, b: Span) {
    // Two additions at the same place, or an addition at the edge of a word, can sit together.
    if (a.start === a.end || b.start === b.end) {
        return a.start > b.start && a.start < b.end;
    }

    return a.start < b.end && b.start < a.end;
}

/**
 * Where a note's words are in the text: by its context, then the reference
 * inside it. Small differences in case, quotes, spacing or punctuation are
 * ignored, as Claude's copies aren't always exact.
 */
export function locate(
    text: string,
    note: Pick<Note, 'kind' | 'reference' | 'context'>,
): { start: number; end: number } | null {
    if (note.kind === 'added' && note.reference.trim() === '') {
        return { start: 0, end: 0 };
    }

    const reference = note.reference.trim();
    const context = note.context.trim() || reference;
    const window = find(text, context, 0, text.length);

    const found = window
        ? find(text, reference, window.start, window.end)
        : find(text, reference, 0, text.length);

    if (!found) {
        return null;
    }

    // An addition goes just after the word before it.
    return note.kind === 'added' ? { start: found.end, end: found.end } : found;
}

const IGNORED = /[\s.,;:!?"'()[\]—–\-“”‘’]/u;

/**
 * Finds `needle` in `text` between `from` and `to`, ignoring case and anything
 * that isn't a letter or number. The match is trimmed to whole characters of
 * the original text.
 */
function find(
    text: string,
    needle: string,
    from: number,
    to: number,
): { start: number; end: number } | null {
    const exact = text.slice(from, to).indexOf(needle);

    if (needle !== '' && exact !== -1) {
        return { start: from + exact, end: from + exact + needle.length };
    }

    const wanted = fold(needle);

    if (wanted === '') {
        return null;
    }

    // The text's letters and numbers, each with where it came from.
    const letters: string[] = [];
    const positions: number[] = [];

    for (let index = from; index < to; index++) {
        if (!IGNORED.test(text[index])) {
            letters.push(text[index].toLowerCase());
            positions.push(index);
        }
    }

    const at = letters.join('').indexOf(wanted);

    if (at === -1) {
        return null;
    }

    return {
        start: positions[at],
        end: positions[at + wanted.length - 1] + 1,
    };
}

function fold(text: string) {
    return text.replace(new RegExp(IGNORED.source, 'gu'), '').toLowerCase();
}

function findWord(text: string, word: string, from: number) {
    const pattern = new RegExp(
        `(?<![\\p{L}\\p{N}])${escape(word)}(?![\\p{L}\\p{N}])`,
        'iu',
    );
    const match = pattern.exec(text.slice(from));

    return match
        ? {
              start: from + match.index,
              end: from + match.index + match[0].length,
          }
        : null;
}

function escape(text: string) {
    return text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

/** How many notes of each kind took points off, and how many didn't. */
export function tally(notes: Note[], hinted: string[] = []) {
    const counted = notes.filter((note) => note.counts);

    return {
        missed: counted.filter((note) => note.kind === 'missed').length,
        changed: counted.filter((note) => note.kind === 'changed').length,
        added: counted.filter((note) => note.kind === 'added').length,
        hinted: hinted.length,
        allowed: notes.filter((note) => !note.counts && note.kind !== 'moved')
            .length,
        moved: notes.filter((note) => note.kind === 'moved').length,
    };
}

export type Heard = { text: string; different: boolean };

/**
 * What was said, with the parts Claude counted against it marked. Nothing is
 * left out: every word of `said` is in the result, in order.
 */
export function whatWasSaid(said: string, notes: Note[]): Heard[] {
    const ranges: Array<{ start: number; end: number }> = [];

    for (const note of notes) {
        if (!note.counts || note.said.trim() === '') {
            continue;
        }

        const found = find(said, note.said.trim(), 0, said.length);

        if (
            found &&
            !ranges.some(
                (range) => range.start < found.end && found.start < range.end,
            )
        ) {
            ranges.push(found);
        }
    }

    ranges.sort((a, b) => a.start - b.start);

    const heard: Heard[] = [];
    let at = 0;

    for (const range of ranges) {
        if (range.start > at) {
            heard.push({ text: said.slice(at, range.start), different: false });
        }

        heard.push({
            text: said.slice(range.start, range.end),
            different: true,
        });
        at = range.end;
    }

    if (at < said.length) {
        heard.push({ text: said.slice(at), different: false });
    }

    return heard;
}

/**
 * Word for word's notes only name what the mark already shows. They're in
 * app/Grading/WordForWord.php.
 */
const SAYS_NO_MORE = new Set([
    'Not said',
    'Not the exact word',
    'Not the exact words',
    'Not in the text',
]);

/**
 * The notes to list under the card: those it can't show, which are any said
 * out of order and any that couldn't be placed on the text, and those whose
 * explanation adds to the mark, such as Claude's when grading for meaning.
 * With no text, nothing is on the card, so every note is listed.
 */
export function toList(
    text: string | null,
    notes: Note[],
    hinted: string[] = [],
): Note[] {
    if (text === null) {
        return ordered(notes);
    }

    const { unplaced } = toMarks(text, notes, hinted);

    return ordered(
        notes.filter(
            (note) =>
                note.kind === 'moved' ||
                unplaced.includes(note) ||
                (note.note.trim() !== '' &&
                    !SAYS_NO_MORE.has(note.note.trim())),
        ),
    );
}

/** Notes worth reading first: the ones that cost points, then the rest. */
export function ordered(notes: Note[]): Note[] {
    return [
        ...notes.filter((note) => note.counts),
        ...notes.filter((note) => !note.counts),
    ];
}

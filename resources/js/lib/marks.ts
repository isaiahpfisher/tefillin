export type DiffWord = {
    status: 'correct' | 'missing' | 'substituted' | 'inserted' | 'hinted';
    target_index?: number | null;
    target: string | null;
    spoken: string | null;
    counts: boolean;
    forgiveness: string | null;
};

export type MarkKind =
    | 'correct'
    | 'missed'
    | 'changed'
    | 'added'
    | 'hinted'
    // Different wording in a part that passed on its meaning (§5.3).
    | 'reworded'
    // A difference that doesn't count, such as a dropped "the".
    | 'forgiven';

export type Mark = {
    kind: MarkKind;
    /** The word or words as written. Empty for something added. */
    text: string;
    /** What was said there, if anything. */
    said: string | null;
    /** How many words this takes off the score. */
    errors: number;
};

export type Correction = Mark & { before: string; after: string };

/** Target index ranges, end exclusive. */
export type Ranges = Array<[number, number]>;

// Going back over the same words, or saying the reference or question, isn't a
// difference in the text, so it isn't marked there (§5.4, §6.2). It's still in
// what was said.
const HIDDEN = ['restart', 'reference', 'prompt'];

const CONTEXT_WORDS = 2;

/**
 * Turns a word-by-word comparison into what's shown on a results card. Every
 * error that counts ends up in a visible mark.
 *
 * "Don't" is graded as two words, and the second has no text of its own. If
 * that half is wrong, the word it belongs to is marked.
 */
export function toMarks(words: DiffWord[], reworded: Ranges = []): Mark[] {
    const marks: Mark[] = [];
    let inReworded = false;

    for (const word of words) {
        if (word.target_index != null) {
            const index = word.target_index;

            inReworded = reworded.some(
                ([start, end]) => index >= start && index < end,
            );
        }

        const previous = marks[marks.length - 1];

        if (word.status === 'inserted') {
            if (HIDDEN.includes(word.forgiveness ?? '')) {
                continue;
            }

            if (!word.spoken) {
                if (word.counts && previous) {
                    blame(previous, inReworded);
                }

                continue;
            }

            add(marks, {
                kind: !word.counts
                    ? 'forgiven'
                    : inReworded
                      ? 'reworded'
                      : 'added',
                text: '',
                said: word.spoken,
                errors: word.counts ? 1 : 0,
            });
        } else if (!word.target) {
            const whole = marks.findLast((mark) => mark.text !== '');

            if (whole) {
                addSecondHalf(whole, word, inReworded);
            }
        } else {
            add(marks, {
                kind: kindOf(word, inReworded),
                text: word.target,
                // The second half of "it's", said in place of this word.
                said: word.spoken === '' ? (previous?.said ?? '') : word.spoken,
                errors: word.counts ? 1 : 0,
            });
        }
    }

    return marks;
}

function kindOf(word: DiffWord, inReworded: boolean): MarkKind {
    if (word.status === 'hinted') {
        return 'hinted';
    }

    if (word.status === 'correct') {
        return 'correct';
    }

    if (!word.counts) {
        return 'forgiven';
    }

    if (inReworded) {
        return 'reworded';
    }

    return word.status === 'missing' ? 'missed' : 'changed';
}

// Words missed or hinted in a row share one mark.
function add(marks: Mark[], mark: Mark) {
    const previous = marks[marks.length - 1];

    if (
        previous?.kind === mark.kind &&
        (mark.kind === 'missed' || mark.kind === 'hinted')
    ) {
        previous.text += ` ${mark.text}`;
        previous.errors += mark.errors;
    } else if (previous?.kind === mark.kind && mark.kind === 'added') {
        previous.said += ` ${mark.said}`;
        previous.errors += mark.errors;
    } else {
        marks.push(mark);
    }
}

function blame(mark: Mark, inReworded: boolean) {
    mark.errors++;

    if (mark.kind === 'correct' || mark.kind === 'forgiven') {
        mark.kind = inReworded ? 'reworded' : mark.text ? 'changed' : 'added';
    }
}

function addSecondHalf(whole: Mark, word: DiffWord, inReworded: boolean) {
    if (word.status === 'hinted') {
        whole.kind = 'hinted';
        whole.errors += word.counts ? 1 : 0;

        return;
    }

    const said = word.spoken || null;

    if (whole.kind === 'missed' && said && !whole.text.includes(' ')) {
        whole.kind = 'changed';
        whole.said = said;
    } else if (word.status === 'substituted' && said) {
        whole.said = [whole.said, said].filter(Boolean).join(' ');
    }

    if (word.counts) {
        blame(whole, inReworded);
    }
}

/**
 * How many words each kind of mark covers: errors, or for marks that don't
 * count, the marks themselves.
 */
export function tally(marks: Mark[]): Record<MarkKind, number> {
    const counts: Record<MarkKind, number> = {
        correct: 0,
        missed: 0,
        changed: 0,
        added: 0,
        hinted: 0,
        reworded: 0,
        forgiven: 0,
    };

    for (const mark of marks) {
        counts[mark.kind] += mark.kind === 'forgiven' ? 1 : mark.errors;
    }

    return counts;
}

/** The mistakes to work on, each with a few words around it. */
export function corrections(marks: Mark[]): Correction[] {
    return marks.flatMap((mark, index) => {
        if (['correct', 'reworded', 'forgiven'].includes(mark.kind)) {
            return [];
        }

        const before = written(marks.slice(0, index)).slice(-CONTEXT_WORDS);
        const after = written(marks.slice(index + 1)).slice(0, CONTEXT_WORDS);

        return [{ ...mark, before: before.join(' '), after: after.join(' ') }];
    });
}

function written(marks: Mark[]) {
    return marks.flatMap((mark) => (mark.text ? mark.text.split(' ') : []));
}

export type SpokenKind =
    | 'same'
    | 'different'
    | 'reworded'
    | 'hinted'
    // Said, but not counted, such as a restart or the question.
    | 'ignored'
    // Something was left out here.
    | 'gap';

export type Spoken = { kind: SpokenKind; text: string };

/**
 * Everything that was said, in order, for comparing with the text. Unlike the
 * marks, this never leaves out a word, however it was graded.
 */
export function whatWasSaid(
    words: DiffWord[],
    reworded: Ranges = [],
): Spoken[] {
    const spoken: Spoken[] = [];
    let inReworded = false;

    for (const word of words) {
        if (word.target_index != null) {
            const index = word.target_index;

            inReworded = reworded.some(
                ([start, end]) => index >= start && index < end,
            );
        }

        const kind = spokenKind(word, inReworded);
        const previous = spoken[spoken.length - 1];

        if (word.spoken) {
            if (previous?.kind === kind) {
                previous.text += ` ${word.spoken}`;
            } else {
                spoken.push({ kind, text: word.spoken });
            }
        } else if (word.spoken === null && kind === 'different') {
            if (previous?.kind !== 'gap') {
                spoken.push({ kind: 'gap', text: '' });
            }
        }
    }

    return spoken;
}

function spokenKind(word: DiffWord, inReworded: boolean): SpokenKind {
    if (word.status === 'hinted') {
        return 'hinted';
    }

    if (word.status === 'correct') {
        return 'same';
    }

    if (!word.counts) {
        return 'ignored';
    }

    return inReworded ? 'reworded' : 'different';
}

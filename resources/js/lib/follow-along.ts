import { core } from '@/lib/fade';

/** How far past the next word a heard word may match, for a skipped word. */
const LOOK_AHEAD = 3;

const NUMBERS: Record<string, string> = {
    '1': 'one',
    '2': 'two',
    '3': 'three',
    '4': 'four',
    '5': 'five',
    '6': 'six',
    '7': 'seven',
    '8': 'eight',
    '9': 'nine',
    '10': 'ten',
    '11': 'eleven',
    '12': 'twelve',
    '13': 'thirteen',
    '14': 'fourteen',
    '15': 'fifteen',
    '16': 'sixteen',
    '17': 'seventeen',
    '18': 'eighteen',
    '19': 'nineteen',
    '20': 'twenty',
};

/** A word as it's compared: lowercase, no accents or punctuation. */
export function normalize(word: string): string {
    const plain = core(word)
        .normalize('NFD')
        .replace(/\p{M}/gu, '')
        .toLowerCase()
        .replace(/[’']/g, '');

    return NUMBERS[plain] ?? plain;
}

/**
 * Whether a heard word is close enough to the text's. The transcriber
 * mishears, and learning isn't graded, so a near miss counts: "sun" for
 * "Son", or "believe" for "believeth".
 */
export function sameWord(heard: string, written: string): boolean {
    if (heard === written) {
        return true;
    }

    if (heard[0] !== written[0] || Math.min(heard.length, written.length) < 3) {
        return false;
    }

    const allowed = Math.max(heard.length, written.length) >= 7 ? 2 : 1;

    return distance(heard, written) <= allowed;
}

/**
 * How many words of the text have been reached, following the live
 * transcript (§6.6). Words that match nothing nearby, such as "um", a restart,
 * or a reference read aloud, are passed over. Hinted words count as reached.
 *
 * It's worked out from the whole transcript each time, as the transcriber
 * revises what it heard.
 */
export function follow(
    list: string[],
    transcript: string,
    hinted: ReadonlySet<number> = new Set(),
): number {
    const written = list.map(normalize);
    let reached = skipHinted(0, written, hinted);

    for (const word of transcript.split(/\s+/)) {
        const heard = normalize(word);

        if (heard === '' || reached >= written.length) {
            continue;
        }

        const last = Math.min(written.length - 1, reached + LOOK_AHEAD);

        for (let index = reached; index <= last; index++) {
            if (sameWord(heard, written[index])) {
                reached = skipHinted(index + 1, written, hinted);

                break;
            }
        }
    }

    return reached;
}

function skipHinted(
    from: number,
    written: string[],
    hinted: ReadonlySet<number>,
): number {
    let index = from;

    // A word that's only punctuation, such as a dash, can't be said.
    while (
        index < written.length &&
        (hinted.has(index) || written[index] === '')
    ) {
        index++;
    }

    return index;
}

function distance(a: string, b: string): number {
    let previous = Array.from({ length: b.length + 1 }, (_, index) => index);

    for (let i = 1; i <= a.length; i++) {
        const current = [i];

        for (let j = 1; j <= b.length; j++) {
            current[j] = Math.min(
                previous[j] + 1,
                current[j - 1] + 1,
                previous[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1),
            );
        }

        previous = current;
    }

    return previous[b.length];
}

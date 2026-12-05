/**
 * How the text fades while learning (§6.6). Each round shows less: all of it,
 * then a third of the words blanked, then two thirds, then first letters,
 * then nothing but the reference or question.
 */
export const ROUNDS = 5;

/** How a word is shown in a round, until it's said. */
export type Shown = 'word' | 'blank' | 'initial' | 'gone';

/** Short, common words go last, so the words that carry the meaning fade first. */
const COMMON = new Set([
    'a',
    'an',
    'and',
    'as',
    'at',
    'be',
    'but',
    'by',
    'for',
    'he',
    'his',
    'him',
    'i',
    'in',
    'is',
    'it',
    'me',
    'my',
    'of',
    'on',
    'or',
    'so',
    'that',
    'the',
    'to',
    'unto',
    'we',
    'with',
    'ye',
]);

export function words(text: string): string[] {
    return text.split(/\s+/).filter((word) => word !== '');
}

/** The letters of a word, without punctuation around it. */
export function core(word: string): string {
    return word.replace(/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/gu, '');
}

/**
 * A word as its first letter, such as "lo·ved," → "l·,". The same form as
 * Hide text in the library, so the two agree.
 */
export function initial(word: string): string {
    return word.replace(/(\p{L})[\p{L}’']*/u, '$1·');
}

/**
 * Each word's place in the order they fade: longer, less common words first,
 * then the rest by a fixed shuffle, so a round looks the same every time.
 */
function fadeOrder(list: string[]): number[] {
    const score = (index: number) => {
        const letters = core(list[index]).toLowerCase();
        const common = COMMON.has(letters) ? 0 : 1;
        // Knuth's multiplicative hash: a fixed, even spread.
        const tie = ((index + 1) * 2654435761) % 4294967296;

        return [common, Math.min(letters.length, 8), tie];
    };

    return list
        .map((_, index) => index)
        .sort((a, b) => {
            const [ca, la, ta] = score(a);
            const [cb, lb, tb] = score(b);

            return cb - ca || lb - la || tb - ta;
        });
}

/**
 * How each word is shown in a round, from 1 to ROUNDS. Rounds 2 and 3 blank
 * whole words, and everything blanked in round 2 stays blanked in round 3.
 */
export function shownAt(list: string[], round: number): Shown[] {
    if (round <= 1) {
        return list.map(() => 'word');
    }

    if (round === 4) {
        return list.map(() => 'initial');
    }

    if (round >= ROUNDS) {
        return list.map(() => 'gone');
    }

    const share = round === 2 ? 1 / 3 : 2 / 3;
    const blanked = new Set(
        fadeOrder(list).slice(0, Math.ceil(list.length * share)),
    );

    return list.map((_, index) => (blanked.has(index) ? 'blank' : 'word'));
}

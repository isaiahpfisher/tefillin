import { describe, expect, it } from 'vite-plus/test';
import { corrections, tally, toMarks, whatWasSaid } from './marks';
import type { DiffWord } from './marks';

let next = 0;

function word(
    status: DiffWord['status'],
    target: string | null,
    spoken: string | null,
    counts = status !== 'correct',
    forgiveness: string | null = null,
): DiffWord {
    return {
        status,
        target_index: target === null ? null : next++,
        target,
        spoken,
        counts,
        forgiveness,
    };
}

const right = (text: string) => word('correct', text, text);
const missed = (text: string) => word('missing', text, null);

// In the order the grader returns them, with target indexes from 0.
function marksOf(build: () => DiffWord[], reworded?: Array<[number, number]>) {
    next = 0;
    const words = build();
    const marks = toMarks(words, reworded);

    // Every error that counts must be in a mark the user can see.
    expect(marks.reduce((total, mark) => total + mark.errors, 0)).toBe(
        words.filter((item) => item.counts).length,
    );
    expect(
        marks.filter((mark) => mark.kind === 'correct' && mark.errors > 0),
    ).toEqual([]);

    return marks;
}

describe('toMarks', () => {
    it('keeps the text as written, with what was said beside it', () => {
        const marks = marksOf(() => [
            right('in'),
            word('substituted', 'mine', 'my'),
            right('heart'),
        ]);

        expect(marks[1]).toEqual({
            kind: 'changed',
            text: 'mine',
            said: 'my',
            errors: 1,
        });
    });

    it('joins words missed in a row, and words added in a row', () => {
        const marks = marksOf(() => [
            missed('again'),
            missed('I'),
            missed('say'),
            word('inserted', null, 'very'),
            word('inserted', null, 'much'),
        ]);

        expect(marks.map(({ kind, text, said }) => [kind, text, said])).toEqual(
            [
                ['missed', 'again I say', null],
                ['added', '', 'very much'],
            ],
        );
    });

    it('marks "cannot" when only "can" was said', () => {
        const marks = marksOf(() => [
            word('correct', 'cannot', 'can'),
            word('missing', '', null),
            right('serve'),
        ]);

        expect(marks[0]).toMatchObject({
            kind: 'changed',
            text: 'cannot',
            said: 'can',
        });
    });

    it('marks "can" when "can\'t" was said', () => {
        const marks = marksOf(() => [
            word('correct', 'can', "can't"),
            word('inserted', null, ''),
            right('serve'),
        ]);

        expect(marks[0]).toMatchObject({ kind: 'changed', said: "can't" });
    });

    it('shows "it\'s" as what was said for "it was"', () => {
        const marks = marksOf(() => [
            word('correct', 'it', "it's"),
            word('substituted', 'was', ''),
        ]);

        expect(marks[1]).toMatchObject({
            kind: 'changed',
            text: 'was',
            said: "it's",
        });
    });

    it('shows both halves of a contraction missed as one word', () => {
        const marks = marksOf(() => [
            missed("don't"),
            word('missing', '', null),
        ]);

        expect(marks).toEqual([
            { kind: 'missed', text: "don't", said: null, errors: 2 },
        ]);
    });

    it('hides restarts and the reference, and softens what is forgiven', () => {
        const marks = marksOf(() => [
            word('inserted', null, 'John', false, 'reference'),
            word('inserted', null, 'For', false, 'restart'),
            word('missing', 'the', null, false, 'function_word'),
            right('world'),
        ]);

        expect(marks.map((mark) => mark.kind)).toEqual(['forgiven', 'correct']);
    });

    it('shows rewording instead of mistakes where the meaning passed', () => {
        const marks = marksOf(
            () => [
                word('substituted', 'everlasting', 'eternal'),
                word('inserted', null, 'good'),
                missed('life'),
                missed('today'),
            ],
            [[0, 2]],
        );

        expect(marks.map((mark) => mark.kind)).toEqual([
            'reworded',
            'reworded',
            'reworded',
            'missed',
        ]);
    });
});

describe('tally and corrections', () => {
    const build = () => [
        right('hid'),
        right('in'),
        word('substituted', 'mine', 'my'),
        right('heart,'),
        right('that'),
        missed('not'),
        word('missing', 'the', null, false, 'function_word'),
    ];

    it('counts each kind of mark', () => {
        expect(tally(marksOf(build))).toMatchObject({
            missed: 1,
            changed: 1,
            added: 0,
            forgiven: 1,
        });
    });

    it('lists only mistakes, with the words around them', () => {
        expect(
            corrections(marksOf(build)).map(({ before, text, after }) => [
                before,
                text,
                after,
            ]),
        ).toEqual([
            ['hid in', 'mine', 'heart, that'],
            ['heart, that', 'not', 'the'],
        ]);
    });
});

describe('whatWasSaid', () => {
    const everything = () => [
        word('inserted', null, 'What is it?', false, 'prompt'),
        word('inserted', null, 'The chief', false, 'restart'),
        right('The'),
        word('substituted', 'chief', 'primary'),
        word('substituted', 'a', 'the', false, 'function_word'),
        missed('end'),
        missed('of'),
        word('hinted', 'man', 'man'),
        word('inserted', null, 'very'),
        word('inserted', null, 'much'),
        word('missing', 'and', null, false, 'function_word'),
        word('correct', 'cannot', 'can'),
        word('missing', '', null),
    ];

    it('never leaves out a word, whatever its grade', () => {
        for (const reworded of [[], [[0, 99]]] as Array<
            Array<[number, number]>
        >) {
            next = 0;
            const words = everything();

            expect(
                whatWasSaid(words, reworded)
                    .map(({ text }) => text)
                    .filter(Boolean)
                    .join(' '),
            ).toBe(
                words
                    .map(({ spoken }) => spoken)
                    .filter(Boolean)
                    .join(' '),
            );
        }
    });

    it('shows what differed, and one gap for words left out in a row', () => {
        next = 0;

        expect(whatWasSaid(everything())).toEqual([
            { kind: 'ignored', text: 'What is it? The chief' },
            { kind: 'same', text: 'The' },
            { kind: 'different', text: 'primary' },
            { kind: 'ignored', text: 'the' },
            { kind: 'gap', text: '' },
            { kind: 'hinted', text: 'man' },
            { kind: 'different', text: 'very much' },
            { kind: 'same', text: 'can' },
            { kind: 'gap', text: '' },
        ]);
    });

    it('shows rewording without gaps where all the meaning was kept', () => {
        next = 0;
        const words = [
            word('substituted', 'Man’s', 'The'),
            word('inserted', null, 'primary'),
            missed('chief'),
            right('end'),
        ];

        expect(whatWasSaid(words, [[0, 3]])).toEqual([
            { kind: 'reworded', text: 'The primary' },
            { kind: 'same', text: 'end' },
        ]);
    });

    it('is empty when nothing was said', () => {
        next = 0;

        expect(
            whatWasSaid([missed('For'), missed('God')]).filter(
                ({ text }) => text,
            ),
        ).toEqual([]);
    });
});

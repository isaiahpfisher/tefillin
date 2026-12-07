import { describe, expect, it } from 'vite-plus/test';
import { locate, tally, toList, toMarks, whatWasSaid } from './marks';
import type { Note } from './marks';

const john = 'For God so loved the world, that he gave his only begotten Son.';

function note(overrides: Partial<Note>): Note {
    return {
        kind: 'changed',
        reference: '',
        context: '',
        said: '',
        counts: true,
        note: '',
        ...overrides,
    };
}

function rebuilt(text: string, notes: Note[], hinted: string[] = []) {
    return toMarks(text, notes, hinted)
        .marks.map((mark) => mark.text)
        .join('');
}

describe('toMarks', () => {
    it('always reads as the text', () => {
        const notes = [
            note({
                reference: 'Son',
                context: 'begotten Son',
                said: 'sun',
                counts: false,
            }),
            note({
                kind: 'missed',
                reference: 'only',
                context: 'his only begotten',
            }),
            note({
                kind: 'added',
                reference: 'world,',
                context: 'the world, that',
                said: 'and all',
            }),
        ];

        expect(rebuilt(john, notes, ['gave'])).toBe(john);
    });

    it('marks each kind of note', () => {
        const { marks } = toMarks(john, [
            note({ reference: 'loved', context: 'so loved the', said: 'love' }),
            note({
                kind: 'missed',
                reference: 'only',
                context: 'his only begotten',
            }),
            note({
                reference: 'Son',
                context: 'Son',
                said: 'sun',
                counts: false,
            }),
            note({
                kind: 'added',
                reference: 'world,',
                context: 'world,',
                said: 'whole',
            }),
        ]);

        expect(marks.filter((mark) => mark.kind !== 'text')).toEqual([
            { kind: 'changed', text: 'loved', said: 'love', note: null },
            { kind: 'added', text: '', said: 'whole', note: null },
            { kind: 'missed', text: 'only', said: null, note: null },
            { kind: 'allowed', text: 'Son', said: 'sun', note: null },
        ]);
    });

    it('uses the context to find a word that appears more than once', () => {
        const text = 'the LORD is my shepherd; the LORD is good';
        const { marks } = toMarks(text, [
            note({
                reference: 'the LORD',
                context: 'the LORD is good',
                said: 'god',
            }),
        ]);

        const index = marks.findIndex((mark) => mark.kind === 'changed');

        expect(
            marks
                .slice(0, index)
                .map((mark) => mark.text)
                .join(''),
        ).toBe('the LORD is my shepherd; ');
    });

    it('finds words despite small differences in case, quotes and punctuation', () => {
        expect(
            locate('Man’s chief end is to glorify God', {
                kind: 'changed',
                reference: "man's chief end",
                context: "man's chief end",
            }),
        ).toEqual({ start: 0, end: 15 });
    });

    it('puts an addition at the start when it came first', () => {
        const { marks } = toMarks(john, [
            note({
                kind: 'added',
                reference: '',
                said: 'John 3:16',
                counts: false,
            }),
        ]);

        expect(marks[0]).toMatchObject({
            kind: 'allowed',
            text: '',
            said: 'John 3:16',
        });
    });

    it('lists notes it can’t place, so none that count go unseen', () => {
        const missing = note({
            reference: 'everlasting',
            context: 'everlasting',
            said: 'eternal',
        });
        const { unplaced } = toMarks(john, [missing]);

        expect(unplaced).toEqual([missing]);
    });

    it('lists a note that overlaps one already placed', () => {
        const second = note({
            kind: 'missed',
            reference: 'loved the',
            context: 'loved the',
        });
        const { unplaced } = toMarks(john, [
            note({
                reference: 'so loved',
                context: 'so loved',
                said: 'so much loved',
            }),
            second,
        ]);

        expect(unplaced).toEqual([second]);
    });

    it('highlights hinted words in order, joining those in a row', () => {
        const { marks } = toMarks(john, [], ['his', 'only']);

        expect(marks.filter((mark) => mark.kind === 'hinted')).toEqual([
            { kind: 'hinted', text: 'his only', said: null, note: null },
        ]);
    });

    it('doesn’t mark moved verses on the text', () => {
        const { marks, unplaced } = toMarks(john, [
            note({
                kind: 'moved',
                reference: john,
                context: john,
                counts: false,
            }),
        ]);

        expect(marks).toEqual([
            { kind: 'text', text: john, said: null, note: null },
        ]);
        expect(unplaced).toEqual([]);
    });
});

describe('tally', () => {
    it('counts what took points off separately from what didn’t', () => {
        expect(
            tally(
                [
                    note({ kind: 'missed' }),
                    note({ kind: 'changed' }),
                    note({ kind: 'changed', counts: false }),
                    note({ kind: 'moved', counts: false }),
                ],
                ['the'],
            ),
        ).toEqual({
            missed: 1,
            changed: 1,
            added: 0,
            hinted: 1,
            allowed: 1,
            moved: 1,
        });
    });
});

describe('whatWasSaid', () => {
    it('never drops a word', () => {
        const said =
            'for god so love the world that he gave his only begotten sun';
        const heard = whatWasSaid(said, [
            note({ said: 'love' }),
            note({ said: 'sun', counts: false }),
            note({ said: 'not said at all' }),
        ]);

        expect(heard.map((part) => part.text).join('')).toBe(said);
    });

    it('marks only what counted', () => {
        const heard = whatWasSaid('so love the world', [
            note({ said: 'love' }),
            note({ said: 'world', counts: false }),
        ]);

        expect(heard).toEqual([
            { text: 'so ', different: false },
            { text: 'love', different: true },
            { text: ' the world', different: false },
        ]);
    });
});

describe('toList', () => {
    const changed = note({
        reference: 'Son',
        context: 'begotten Son',
        said: 'son',
        note: 'Not the exact word',
    });
    const explained = note({
        kind: 'missed',
        reference: 'only begotten',
        context: 'his only begotten Son',
        note: 'Leaves out that he was the only Son.',
    });
    const moved = note({ kind: 'moved', note: 'Said in a different place' });
    const lost = note({
        reference: 'daughter',
        context: 'his daughter',
        said: 'son',
        note: 'Not the exact word',
    });

    it('leaves out notes that only name a mark on the card', () => {
        expect(toList(john, [changed])).toEqual([]);
    });

    it('keeps an explanation, anything out of order, and anything not placed', () => {
        expect(toList(john, [changed, explained, moved, lost])).toEqual([
            explained,
            moved,
            lost,
        ]);
    });

    it('lists every note when there is no text to mark', () => {
        expect(toList(null, [changed])).toEqual([changed]);
    });
});

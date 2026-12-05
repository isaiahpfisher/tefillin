import { describe, expect, it } from 'vite-plus/test';
import { core, initial, shownAt, words } from './fade';

const john = words(
    'For God so loved the world, that he gave his only begotten Son, that whosoever believeth in him should not perish, but have everlasting life.',
);

const blanked = (round: number) =>
    shownAt(john, round).flatMap((shown, index) =>
        shown === 'blank' ? [index] : [],
    );

describe('shownAt', () => {
    it('shows every word in the first round', () => {
        expect(shownAt(john, 1).every((shown) => shown === 'word')).toBe(true);
    });

    it('blanks a third, then two thirds, of the words', () => {
        expect(blanked(2)).toHaveLength(Math.ceil(john.length / 3));
        expect(blanked(3)).toHaveLength(Math.ceil((john.length * 2) / 3));
    });

    it('keeps blanked words blanked in the next round', () => {
        const third = new Set(blanked(3));

        expect(blanked(2).every((index) => third.has(index))).toBe(true);
    });

    it('fades the words that carry the meaning before small ones', () => {
        const first = blanked(2).map((index) => core(john[index]));

        expect(first).toContain('everlasting');
        expect(first).not.toContain('the');
    });

    it('looks the same every time', () => {
        expect(shownAt(john, 2)).toEqual(shownAt([...john], 2));
    });

    it('shows first letters, then nothing', () => {
        expect(new Set(shownAt(john, 4))).toEqual(new Set(['initial']));
        expect(new Set(shownAt(john, 5))).toEqual(new Set(['gone']));
    });

    it('handles one word and no words', () => {
        expect(shownAt(['Jesus'], 2)).toEqual(['blank']);
        expect(shownAt([], 3)).toEqual([]);
    });
});

describe('words', () => {
    it('keeps punctuation with its word', () => {
        expect(words('  Rejoice in the Lord alway:  and again ')).toEqual([
            'Rejoice',
            'in',
            'the',
            'Lord',
            'alway:',
            'and',
            'again',
        ]);
        expect(core('“alway:”')).toBe('alway');
    });

    it('shows a first letter as Hide text does', () => {
        expect(initial('world,')).toBe('w·,');
        expect(initial('Lord’s')).toBe('L·');
    });
});

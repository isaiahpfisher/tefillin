import { describe, expect, it } from 'vite-plus/test';
import { initiallyTicked, selection } from './passages';
import type { FoundPassage } from './passages';

const passage = (
    label: string,
    from: number,
    to: number,
    in_library = false,
): FoundPassage => ({
    label,
    why: '',
    ranges: [{ book: 49, chapter: 6, from, to }],
    verses: null,
    verse_count: to - from + 1,
    in_library,
});

const found = [
    passage('Ephesians 6:10–18', 10, 18),
    passage('Ephesians 6:1', 1, 1),
    passage('Ephesians 6:4', 4, 4, true),
];

describe('initiallyTicked', () => {
    it('ticks every passage not already in the library', () => {
        expect(initiallyTicked(found)).toEqual([0, 1]);
    });
});

describe('selection', () => {
    it('counts the ticked passages and their verses', () => {
        const result = selection(found, [0, 1]);

        expect(result.label).toBe('Add 2 passages (10 verses)');
        expect(result.ranges).toEqual([
            { book: 49, chapter: 6, from: 10, to: 18 },
            { book: 49, chapter: 6, from: 1, to: 1 },
        ]);
    });

    it('uses the singular for one', () => {
        expect(selection(found, [1]).label).toBe('Add 1 passage (1 verse)');
    });

    it('adds nothing when nothing is ticked', () => {
        const result = selection(found, []);

        expect(result.passages).toBe(0);
        expect(result.ranges).toEqual([]);
        expect(result.label).toBe('Add');
    });
});

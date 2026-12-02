import { describe, expect, it } from 'vite-plus/test';
import {
    canMoveItem,
    combineWithAbove,
    moveItem,
    startSection,
} from './sections';

type Section = { id?: number; title: string; units: string[] };

const text = (): Section[] => [
    { id: 1, title: 'One', units: ['a', 'b', 'c'] },
    { id: 2, title: 'Two', units: ['d', 'e'] },
    { id: 3, title: 'Three', units: ['f'] },
];

const units = (sections: Section[]) => sections.map(({ units }) => units);

describe('startSection', () => {
    const create = (units: string[]): Section => ({ title: '', units });

    it('moves the item and those after it into a new section', () => {
        const result = startSection(text(), 0, 1, create);

        expect(units(result)).toEqual([['a'], ['b', 'c'], ['d', 'e'], ['f']]);
        expect(result.map(({ id }) => id)).toEqual([1, undefined, 2, 3]);
    });

    it('does nothing at the first item, which already starts one', () => {
        expect(startSection(text(), 1, 0, create)).toEqual(text());
    });
});

describe('combineWithAbove', () => {
    it('keeps every item in order and the title above', () => {
        const result = combineWithAbove(text(), 1);

        expect(units(result)).toEqual([['a', 'b', 'c', 'd', 'e'], ['f']]);
        expect(result[0]).toMatchObject({ id: 1, title: 'One' });
    });

    it('does nothing to the first section', () => {
        expect(combineWithAbove(text(), 0)).toEqual(text());
    });
});

describe('moveItem', () => {
    it('reorders items within a section', () => {
        expect(units(moveItem(text(), 0, 0, 1))[0]).toEqual(['b', 'a', 'c']);
        expect(units(moveItem(text(), 0, 2, -1))[0]).toEqual(['a', 'c', 'b']);
    });

    it('moves an item at the edge into the section next to it', () => {
        expect(units(moveItem(text(), 0, 2, 1))).toEqual([
            ['a', 'b'],
            ['c', 'd', 'e'],
            ['f'],
        ]);
        expect(units(moveItem(text(), 1, 0, -1))).toEqual([
            ['a', 'b', 'c', 'd'],
            ['e'],
            ['f'],
        ]);
    });

    it('stops at the ends of the text', () => {
        expect(canMoveItem(text(), 0, 0, -1)).toBe(false);
        expect(canMoveItem(text(), 2, 0, 1)).toBe(false);
        expect(moveItem(text(), 0, 0, -1)).toEqual(text());
    });

    it('never empties a section', () => {
        expect(canMoveItem(text(), 2, 0, -1)).toBe(false);
        expect(moveItem(text(), 2, 0, -1)).toEqual(text());
    });
});

import { describe, expect, it } from 'vite-plus/test';
import { daysBetween, practiceToday, spanOfDays, whenDue } from './dates';

describe('whenDue', () => {
    it('says today for anything due or overdue', () => {
        expect(whenDue('2026-12-04', '2026-12-04')).toBe('Today');
        expect(whenDue('2026-11-01', '2026-12-04')).toBe('Today');
    });

    it('counts forward in plain words', () => {
        expect(whenDue('2026-12-05', '2026-12-04')).toBe('Tomorrow');
        expect(whenDue('2026-12-12', '2026-12-04')).toBe('In 8 days');
        expect(whenDue('2026-12-25', '2026-12-04')).toBe('In 3 weeks');
        expect(whenDue('2027-03-04', '2026-12-04')).toBe('In about 3 months');
    });
});

describe('spans and days', () => {
    it('rounds longer spans', () => {
        expect(spanOfDays(1)).toBe('1 day');
        expect(spanOfDays(19)).toBe('3 weeks');
        expect(spanOfDays(43)).toBe('6 weeks');
        expect(spanOfDays(31 * 2)).toBe('about 2 months');
        expect(spanOfDays(31)).toBe('4 weeks');
    });

    it('counts days across a time change', () => {
        expect(daysBetween('2026-11-01', '2026-11-02')).toBe(1);
        expect(daysBetween('2026-03-07', '2026-03-09')).toBe(2);
    });

    it('rolls the practice day over at 4 AM', () => {
        expect(practiceToday(new Date(2026, 11, 5, 3, 59))).toBe('2026-12-04');
        expect(practiceToday(new Date(2026, 11, 5, 4, 0))).toBe('2026-12-05');
    });
});

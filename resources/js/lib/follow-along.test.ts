import { describe, expect, it } from 'vite-plus/test';
import { words } from './fade';
import { follow, normalize, sameWord } from './follow-along';

const john = words(
    'For God so loved the world, that he gave his only begotten Son',
);
const philippians = words(
    'Rejoice in the Lord alway: and again I say, Rejoice.',
);

describe('follow', () => {
    it('follows the words as they’re said', () => {
        expect(follow(john, '')).toBe(0);
        expect(follow(john, 'for god so loved')).toBe(4);
        expect(
            follow(
                john,
                'For God so loved the world that he gave his only begotten Son',
            ),
        ).toBe(john.length);
    });

    it('accepts a word the transcriber misheard', () => {
        expect(
            follow(
                john,
                'for god so loved the world that he gave his only begotten sun',
            ),
        ).toBe(john.length);
    });

    it('passes over fillers, restarts, and a reference read aloud', () => {
        expect(
            follow(john, 'John 3:16 for god so um for god so loved the'),
        ).toBe(5);
    });

    it('moves past a skipped word', () => {
        expect(follow(john, 'for god loved')).toBe(4);
    });

    it('doesn’t jump to a repeated word at the end', () => {
        expect(follow(philippians, 'rejoice')).toBe(1);
        expect(follow(philippians, 'rejoice rejoice')).toBe(1);
    });

    it('counts hinted words as reached', () => {
        expect(follow(john, 'for god', new Set([2]))).toBe(3);
        expect(follow(john, '', new Set([0]))).toBe(1);
    });

    it('follows a revised transcript from the start', () => {
        expect(follow(john, 'for god so loved')).toBe(4);
        expect(follow(john, 'for guard')).toBe(1);
    });
});

describe('matching words', () => {
    it('ignores case, punctuation, and number forms', () => {
        expect(normalize('“World,”')).toBe('world');
        expect(normalize('3')).toBe('three');
        expect(normalize('Lord’s')).toBe('lords');
    });

    it('allows a near miss, but not a different word', () => {
        expect(sameWord('believe', 'believeth')).toBe(true);
        expect(sameWord('sun', 'son')).toBe(true);
        expect(sameWord('he', 'me')).toBe(false);
        expect(sameWord('in', 'is')).toBe(false);
        expect(sameWord('world', 'word')).toBe(true);
        expect(sameWord('loved', 'gave')).toBe(false);
    });
});

import {
    WordAdded,
    WordAllowed,
    WordChanged,
    WordMissed,
} from '@/components/index-card';
import type { Mark } from '@/lib/marks';

/** Corrections longer than this follow inline, so they can wrap. */
const LONGEST_ABOVE = 3;

// After reciting: what was said, marked up in red pencil where it differs
// from the text (§6.5). Where it matched, the text's own words are shown.
export function ResultWords({ marks }: { marks: Mark[] }) {
    return (
        <>
            {marks.map((mark, index) => (
                <ResultWord key={index} mark={mark} first={index === 0} />
            ))}
        </>
    );
}

function ResultWord({ mark, first }: { mark: Mark; first: boolean }) {
    const { kind, text, said } = mark;
    // An addition comes straight after a word, and the text after it brings
    // its own space or punctuation. One at the very start needs a space after.
    const before = first ? '' : ' ';
    const after = first ? ' ' : '';

    switch (kind) {
        case 'missed':
            return <WordMissed inline={long(text)}>{text}</WordMissed>;
        case 'changed':
            if (text === '') {
                return (
                    <>
                        {before}
                        <WordAdded>{said}</WordAdded>
                        {after}
                    </>
                );
            }

            return said ? (
                <WordChanged said={said} inline={long(text) || long(said)}>
                    {text}
                </WordChanged>
            ) : (
                <WordMissed inline={long(text)}>{text}</WordMissed>
            );
        case 'added':
            return (
                <>
                    {before}
                    <WordAdded>{said}</WordAdded>
                    {after}
                </>
            );
        case 'hinted':
            return (
                <span className="bg-hint box-decoration-clone px-0.5 text-hint-foreground">
                    <span className="sr-only">(hint: </span>
                    {text}
                    <span className="sr-only">)</span>
                </span>
            );
        case 'allowed':
            return text === '' ? (
                <>
                    {before}
                    <WordAdded counts={false}>{said}</WordAdded>
                    {after}
                </>
            ) : (
                <WordAllowed
                    said={said && !long(said) && !long(text) ? said : null}
                    reworded={false}
                >
                    {said && (long(said) || long(text)) ? said : text}
                </WordAllowed>
            );
        default:
            return <>{text}</>;
    }
}

function long(words: string | null) {
    return (words ?? '').trim().split(/\s+/).length > LONGEST_ABOVE;
}

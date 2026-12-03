import {
    WordAdded,
    WordAllowed,
    WordChanged,
    WordMissed,
} from '@/components/index-card';
import type { Mark } from '@/lib/marks';

const LONGEST_ADDITION = 4;

// After reciting: the full text, marked up (§6.5). The text always reads as
// written; what was said instead sits above it.
export function ResultWords({ marks }: { marks: Mark[] }) {
    return (
        <>
            {marks.map((mark, index) => (
                <ResultWord key={index} mark={mark} />
            ))}
        </>
    );
}

function ResultWord({ mark }: { mark: Mark }) {
    const { kind, text, said } = mark;

    switch (kind) {
        case 'missed':
            return <WordMissed>{text}</WordMissed>;
        case 'changed':
            return text === '' ? (
                <WordAdded>{shorten(said ?? '')}</WordAdded>
            ) : (
                <WordChanged said={shorten(said ?? '')}>{text}</WordChanged>
            );
        case 'added':
            return (
                <>
                    {' '}
                    <WordAdded>{shorten(said ?? '')}</WordAdded>{' '}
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
                    {' '}
                    <WordAdded counts={false}>
                        {shorten(said ?? '')}
                    </WordAdded>{' '}
                </>
            ) : (
                <WordAllowed
                    said={said ? shorten(said) : null}
                    reworded={false}
                >
                    {text}
                </WordAllowed>
            );
        default:
            return <>{text}</>;
    }
}

// What was said stays on one line above the text, so a long stretch would run
// off the card. The notes have all of it.
function shorten(said: string) {
    const words = said.split(' ');
    const shown = LONGEST_ADDITION - 1;

    return words.length > LONGEST_ADDITION
        ? `${words.slice(0, shown).join(' ')}… +${words.length - shown}`
        : said;
}

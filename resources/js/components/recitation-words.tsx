import {
    WordAdded,
    WordAllowed,
    WordChanged,
    WordGap,
    WordMissed,
} from '@/components/index-card';
import type { Mark } from '@/lib/marks';
import type { Judgment } from '@/lib/recitation-run';
import { cn } from '@/lib/utils';

const LONGEST_ADDITION = 4;

const liveClasses = {
    correct: '',
    wrong: 'word-unmatched',
    ignored: 'text-muted-foreground',
    hinted: 'bg-hint px-0.5 text-hint-foreground',
};

// While reciting: only what was said, with no corrections (§6.3).
export function LiveWords({ judgments }: { judgments: Judgment[] }) {
    return (
        <>
            {judgments.map((judgment, index) => (
                <span key={index}>
                    {judgment.status === 'skipped' ? (
                        <WordGap />
                    ) : (
                        <span className={cn(liveClasses[judgment.status])}>
                            {judgment.text}
                        </span>
                    )}{' '}
                </span>
            ))}
        </>
    );
}

// After reciting: the full text, marked up (§6.5).
export function ResultWords({ marks }: { marks: Mark[] }) {
    return (
        <>
            {marks.map((mark, index) => (
                <span key={index}>
                    <ResultWord mark={mark} />{' '}
                </span>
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
            return <WordChanged said={said ?? ''}>{text}</WordChanged>;
        case 'added':
            return <WordAdded>{shorten(said ?? '')}</WordAdded>;
        case 'hinted':
            return (
                <span className="bg-hint box-decoration-clone px-0.5 text-hint-foreground">
                    <span className="sr-only">(hint: </span>
                    {text}
                    <span className="sr-only">)</span>
                </span>
            );
        case 'reworded':
        case 'forgiven':
            return text === '' ? (
                <WordAdded counts={false}>{shorten(said ?? '')}</WordAdded>
            ) : (
                <WordAllowed said={said} reworded={kind === 'reworded'}>
                    {text}
                </WordAllowed>
            );
        default:
            return <>{text}</>;
    }
}

// What was added stays on one line above the text, so a long stretch would run
// off the card. What to work on has all of it.
function shorten(said: string) {
    const words = said.split(' ');
    const shown = LONGEST_ADDITION - 1;

    return words.length > LONGEST_ADDITION
        ? `${words.slice(0, shown).join(' ')}… +${words.length - shown}`
        : said;
}

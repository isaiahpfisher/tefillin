import { WordGap, WordMissed, WordSwapped } from '@/components/index-card';
import type { Judgment } from '@/lib/recitation-run';
import { cn } from '@/lib/utils';

export type DiffWord = {
    status: 'correct' | 'missing' | 'substituted' | 'inserted' | 'hinted';
    target_index?: number | null;
    target: string | null;
    spoken: string | null;
    counts: boolean;
    forgiveness: string | null;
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
                        <span
                            className={cn(
                                judgment.status === 'wrong' &&
                                    'text-word-wrong',
                                judgment.status === 'ignored' &&
                                    'text-muted-foreground',
                                judgment.status === 'hinted' &&
                                    'bg-hint text-hint-foreground',
                            )}
                        >
                            {judgment.text}
                        </span>
                    )}{' '}
                </span>
            ))}
        </>
    );
}

// Circling every word of a skipped verse is just noise.
const LONGEST_CIRCLED_RUN = 2;

const isCountedMiss = (word: DiffWord) =>
    word.status === 'missing' && word.counts && Boolean(word.target);

// After reciting: the full text, marked up (§6.5). Clauses that passed on
// meaning (§5.3) are underlined.
export function ResultWords({
    words,
    paraphrased = [],
}: {
    words: DiffWord[];
    paraphrased?: Array<[number, number]>;
}) {
    const isParaphrased = (word: DiffWord) =>
        word.target_index != null &&
        paraphrased.some(
            ([start, end]) =>
                word.target_index! >= start && word.target_index! < end,
        );

    const groups: DiffWord[][] = [];

    words.forEach((word) => {
        const last = groups[groups.length - 1];

        if (last && isCountedMiss(word) && isCountedMiss(last[0])) {
            last.push(word);
        } else {
            groups.push([word]);
        }
    });

    return (
        <>
            {groups.map((group, index) =>
                group.length > LONGEST_CIRCLED_RUN ? (
                    <span key={index}>
                        <span className="word-missed-run">
                            {group.map((word) => word.target).join(' ')}
                        </span>{' '}
                    </span>
                ) : (
                    group.map((word, wordIndex) => (
                        <span key={`${index}-${wordIndex}`}>
                            <span
                                className={cn(
                                    isParaphrased(word) &&
                                        'underline decoration-grade-easy decoration-2 underline-offset-4',
                                )}
                            >
                                <ResultWord word={word} />
                            </span>{' '}
                        </span>
                    ))
                ),
            )}
        </>
    );
}

function ResultWord({ word }: { word: DiffWord }) {
    switch (word.status) {
        case 'hinted':
            return (
                <span className="bg-hint px-0.5 text-hint-foreground">
                    {word.target}
                </span>
            );
        case 'missing':
            // The second half of an expanded contraction has no text.
            if (!word.target) {
                return null;
            }

            return word.counts ? (
                <WordMissed>{word.target}</WordMissed>
            ) : (
                <span className="text-muted-foreground">{word.target}</span>
            );
        case 'substituted':
            return word.counts ? (
                <WordSwapped said={word.spoken ?? ''}>
                    {word.target}
                </WordSwapped>
            ) : (
                <span className="text-muted-foreground">{word.target}</span>
            );
        case 'inserted':
            // Saying the reference aloud isn't part of the recitation (§6.2).
            if (word.forgiveness === 'reference') {
                return null;
            }

            return (
                <span
                    className={cn(
                        'font-pencil',
                        word.counts
                            ? 'text-word-wrong'
                            : 'text-muted-foreground',
                    )}
                >
                    {word.spoken}
                </span>
            );
        default:
            return <>{word.target}</>;
    }
}

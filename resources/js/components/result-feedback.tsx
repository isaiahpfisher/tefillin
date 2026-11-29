import type { ReactNode } from 'react';
import { Caret, WordGap } from '@/components/index-card';
import { corrections, tally, whatWasSaid } from '@/lib/marks';
import type {
    Correction,
    DiffWord,
    Mark,
    MarkKind,
    Ranges,
    SpokenKind,
} from '@/lib/marks';
import { cn } from '@/lib/utils';

const MOST_CORRECTIONS = 6;
const LONGEST_CORRECTION = 8;

const keys: {
    kind: Exclude<MarkKind, 'correct'>;
    label: string;
    sample: ReactNode;
}[] = [
    {
        kind: 'missed',
        label: 'missed',
        sample: <span className="word-missed">word</span>,
    },
    {
        kind: 'changed',
        label: 'changed',
        sample: (
            <>
                <span className="word-changed">word</span>{' '}
                <del className="font-pencil text-word-wrong">said</del>
            </>
        ),
    },
    {
        kind: 'added',
        label: 'added',
        sample: (
            <span className="text-word-wrong">
                <Caret /> <del className="font-pencil">said</del>
            </span>
        ),
    },
    {
        kind: 'hinted',
        label: 'hinted',
        sample: (
            <span className="bg-hint px-0.5 text-hint-foreground">word</span>
        ),
    },
    {
        kind: 'reworded',
        label: 'in your own words',
        sample: (
            <>
                <span className="word-reworded">word</span>{' '}
                <span className="font-pencil text-muted-foreground">said</span>
            </>
        ),
    },
    {
        kind: 'forgiven',
        label: 'not counted',
        sample: <span className="word-forgiven">word</span>,
    },
];

// What each mark on the card means, and how many words it covers. Only marks
// that were used are listed.
export function MarkKey({
    marks,
    outOfOrder = 0,
}: {
    marks: Mark[];
    outOfOrder?: number;
}) {
    const counts = tally(marks);
    const used = keys.filter(({ kind }) => counts[kind] > 0);

    if (used.length === 0 && outOfOrder === 0) {
        return null;
    }

    return (
        <ul
            aria-label="Marks"
            className="flex flex-wrap gap-x-5 gap-y-2 text-sm"
        >
            {used.map(({ kind, label, sample }) => (
                <li key={kind} className="flex items-baseline gap-2">
                    <span
                        aria-hidden="true"
                        className="font-scripture text-base"
                    >
                        {sample}
                    </span>
                    <span>
                        <span className="font-semibold tabular-nums">
                            {counts[kind]}
                        </span>{' '}
                        {label}
                    </span>
                </li>
            ))}
            {outOfOrder > 0 && (
                <li>
                    <span className="font-semibold tabular-nums">
                        {outOfOrder}
                    </span>{' '}
                    out of order
                </li>
            )}
        </ul>
    );
}

const spokenClasses: Record<Exclude<SpokenKind, 'gap'>, string> = {
    same: '',
    different: 'word-unmatched',
    reworded: 'word-reworded',
    hinted: 'bg-hint box-decoration-clone px-0.5 text-hint-foreground',
    ignored: 'text-muted-foreground',
};

// Everything that was heard, to compare with the text above it. Always shown,
// however it was graded, with the parts that differ marked.
export function WhatYouSaid({
    words,
    reworded,
}: {
    words: DiffWord[];
    reworded: Ranges;
}) {
    const spoken = whatWasSaid(words, reworded);
    const heard = spoken.some(({ kind }) => kind !== 'gap');

    return (
        <section aria-label="What you said">
            <h3 className="text-sm font-semibold">What you said</h3>
            {heard ? (
                <p className="mt-1 font-scripture text-lg leading-relaxed">
                    {spoken.map(({ kind, text }, index) => (
                        <span key={index}>
                            {kind === 'gap' ? (
                                <WordGap />
                            ) : (
                                <span className={spokenClasses[kind]}>
                                    {text}
                                </span>
                            )}{' '}
                        </span>
                    ))}
                </p>
            ) : (
                <p className="mt-1 text-sm text-muted-foreground">
                    Nothing was heard here.
                </p>
            )}
        </section>
    );
}

// What the marks mean while reciting.
export function LiveKey() {
    return (
        <p className="flex flex-wrap gap-x-5 gap-y-1 text-sm text-muted-foreground">
            <span>
                <span
                    aria-hidden="true"
                    className="word-unmatched font-scripture"
                >
                    word
                </span>{' '}
                doesn’t match
            </span>
            <span>
                <WordGap /> something was skipped
            </span>
        </p>
    );
}

const labels: Record<Correction['kind'], string> = {
    missed: 'Missed',
    changed: 'Changed',
    added: 'Added',
    hinted: 'Hinted',
    correct: '',
    reworded: '',
    forgiven: '',
};

// Each mistake as a line to study, with the words around it.
export function Corrections({ marks }: { marks: Mark[] }) {
    const all = corrections(marks);

    if (all.length === 0) {
        return null;
    }

    const hidden = all.length - MOST_CORRECTIONS;

    return (
        <section className="border-t pt-3">
            <h3 className="text-sm font-semibold">What to work on</h3>
            <ul className="mt-1 divide-y">
                {all.slice(0, MOST_CORRECTIONS).map((item, index) => (
                    <li
                        key={index}
                        className="grid gap-x-4 gap-y-0.5 py-2 sm:grid-cols-[5rem_1fr] sm:items-baseline"
                    >
                        <span className="text-sm text-muted-foreground">
                            {labels[item.kind]}
                        </span>
                        <span>
                            <span className="font-scripture">
                                <span className="text-muted-foreground">
                                    {item.before}{' '}
                                </span>
                                {item.kind === 'added' ? (
                                    <Said>{item.said}</Said>
                                ) : (
                                    <strong className="font-medium">
                                        {shorten(item.text)}
                                    </strong>
                                )}
                                <span className="text-muted-foreground">
                                    {' '}
                                    {item.after}
                                </span>
                            </span>
                            {item.kind === 'changed' && (
                                <span className="ml-3 text-sm whitespace-nowrap text-muted-foreground">
                                    you said <Said>{item.said}</Said>
                                </span>
                            )}
                        </span>
                    </li>
                ))}
            </ul>
            {hidden > 0 && (
                <p className="text-sm text-muted-foreground">
                    {hidden} more {hidden === 1 ? 'is' : 'are'} marked above.
                </p>
            )}
        </section>
    );
}

function Said({ children }: { children: ReactNode }) {
    return (
        <del className="font-pencil text-base text-word-wrong">{children}</del>
    );
}

function shorten(text: string) {
    const words = text.split(' ');

    return words.length > LONGEST_CORRECTION
        ? `${words.slice(0, LONGEST_CORRECTION - 2).join(' ')}… (${words.length} words)`
        : text;
}

// The score that decided a pass, with what was needed marked on it: accuracy,
// or how much of the meaning was kept.
export function ScoreBar({
    score,
    measure = 'accurate',
    threshold,
    passed,
}: {
    score: number;
    measure?: string;
    threshold: number;
    passed: boolean;
}) {
    return (
        <div>
            <div
                role="img"
                aria-label={`${score}% ${measure}. ${threshold}% is needed to pass.`}
                className="relative h-3"
            >
                <div className="absolute inset-x-0 inset-y-0.5 overflow-hidden rounded-sm border bg-muted">
                    <div
                        className={cn(
                            'h-full',
                            passed ? 'bg-grade-easy' : 'bg-word-wrong',
                        )}
                        style={{ width: `${score}%` }}
                    />
                </div>
                <div
                    className="absolute inset-y-0 w-0.5 -translate-x-1/2 bg-foreground"
                    style={{ left: `${threshold}%` }}
                />
            </div>
            <p
                aria-hidden="true"
                className="mt-1 flex flex-wrap justify-between gap-x-4 text-sm text-muted-foreground"
            >
                <span>
                    {score}% {measure}
                </span>
                <span>{threshold}% to pass</span>
            </p>
        </div>
    );
}

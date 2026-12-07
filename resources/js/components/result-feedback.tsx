import type { ReactNode } from 'react';
import { Caret, Said } from '@/components/index-card';
import { tally, toList, whatWasSaid } from '@/lib/marks';
import type { Note } from '@/lib/marks';
import { cn } from '@/lib/utils';

type Counted = ReturnType<typeof tally>;

const keys: {
    kind: keyof Counted;
    label: string;
    sample: ReactNode;
}[] = [
    {
        kind: 'missed',
        label: 'missed',
        sample: (
            <>
                <Caret className="text-word-wrong" />
                <span className="correction">word</span>
            </>
        ),
    },
    {
        kind: 'changed',
        label: 'changed',
        sample: (
            <>
                <del className="said">said</del>{' '}
                <span className="correction">word</span>
            </>
        ),
    },
    {
        kind: 'added',
        label: 'added',
        sample: <del className="said">said</del>,
    },
    {
        kind: 'hinted',
        label: 'hinted',
        sample: (
            <span className="bg-hint px-0.5 text-hint-foreground">word</span>
        ),
    },
    {
        kind: 'allowed',
        label: 'fine as said',
        sample: <span className="word-forgiven">said</span>,
    },
];

// What each mark on the card means, and how many there are. Only marks that
// were used are listed.
export function MarkKey({
    notes,
    hinted = [],
}: {
    notes: Note[];
    hinted?: string[];
}) {
    const counts = tally(notes, hinted);
    const used = keys.filter(({ kind }) => counts[kind] > 0);

    if (used.length === 0 && counts.moved === 0) {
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
            {counts.moved > 0 && (
                <li>
                    <span className="font-semibold tabular-nums">
                        {counts.moved}
                    </span>{' '}
                    out of order
                </li>
            )}
        </ul>
    );
}

// Everything that was heard, to compare with the text above it. Always shown,
// however it was graded, with the parts that cost points marked.
export function WhatYouSaid({ said, notes }: { said: string; notes: Note[] }) {
    const heard = whatWasSaid(said, notes);

    return (
        <section aria-label="What you said">
            <h3 className="text-sm font-semibold">What you said</h3>
            {said.trim() !== '' ? (
                <p className="mt-1 font-scripture text-lg leading-relaxed">
                    {heard.map(({ text, different }, index) => (
                        <span
                            key={index}
                            className={cn(different && 'word-unmatched')}
                        >
                            {text}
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

const labels: Record<Note['kind'], string> = {
    changed: 'Changed',
    missed: 'Missed',
    added: 'Added',
    moved: 'Moved',
};

// The notes the card can't show, one line each: where it was, what was said,
// and why it matters. Those that cost points come first. Notes that only name
// a mark already on the card are left out (see toList).
export function Notes({
    text,
    notes,
    hinted = [],
}: {
    /** The text the notes are marked on, or null if it couldn't be loaded. */
    text: string | null;
    notes: Note[];
    hinted?: string[];
}) {
    const shown = toList(text, notes, hinted);

    if (shown.length === 0) {
        return null;
    }

    return (
        <section className="border-t pt-3">
            <h3 className="text-sm font-semibold">Notes</h3>
            <ul className="mt-1 divide-y">
                {shown.map((note, index) => (
                    <li
                        key={index}
                        className="grid gap-x-4 gap-y-1 py-2.5 sm:grid-cols-[6.5rem_1fr] sm:items-baseline"
                    >
                        <span className="text-sm">
                            <span
                                className={cn(
                                    'font-medium',
                                    note.counts
                                        ? 'text-word-wrong'
                                        : 'text-muted-foreground',
                                )}
                            >
                                {labels[note.kind]}
                            </span>
                            {!note.counts && note.kind !== 'moved' && (
                                <span className="block text-xs text-muted-foreground">
                                    not counted
                                </span>
                            )}
                        </span>
                        <span className="min-w-0">
                            <Where note={note} />
                            {note.said && note.kind !== 'missed' && (
                                <span className="ml-3 text-sm text-muted-foreground">
                                    you said{' '}
                                    <Said
                                        counts={note.counts}
                                        className="text-base"
                                    >
                                        {note.said}
                                    </Said>
                                </span>
                            )}
                            {note.note && (
                                <span className="mt-0.5 block text-sm text-muted-foreground">
                                    {note.note}
                                </span>
                            )}
                        </span>
                    </li>
                ))}
            </ul>
        </section>
    );
}

const LONGEST_REFERENCE = 12;

// The words from the text, with a little around them.
function Where({ note }: { note: Note }) {
    const reference = shorten(note.reference);

    if (note.kind === 'added' && note.reference === '') {
        return (
            <span className="font-scripture text-muted-foreground">
                At the start
            </span>
        );
    }

    const at = note.context.indexOf(note.reference);
    const before = at > 0 ? note.context.slice(0, at) : '';
    const after = at >= 0 ? note.context.slice(at + note.reference.length) : '';

    return (
        <span className="font-scripture">
            <span className="text-muted-foreground">{before}</span>
            {note.kind === 'added' ? (
                <>
                    <span className="text-muted-foreground">{reference}</span>{' '}
                    <Caret className="text-word-wrong" />
                </>
            ) : (
                <strong className="font-medium">{reference}</strong>
            )}
            <span className="text-muted-foreground">{after}</span>
        </span>
    );
}

function shorten(text: string) {
    const words = text.split(' ');

    return words.length > LONGEST_REFERENCE
        ? `${words.slice(0, LONGEST_REFERENCE - 3).join(' ')} … ${words.slice(-2).join(' ')}`
        : text;
}

// The score that decided a pass, with what was needed marked on it. The score
// itself is written beside it, so only the passing mark is labelled.
export function ScoreBar({
    score,
    threshold,
    passed,
}: {
    score: number;
    threshold: number;
    passed: boolean;
}) {
    return (
        <div>
            <div
                role="img"
                aria-label={`${score}%. ${threshold}% is needed to pass.`}
                className="relative h-3"
            >
                <div className="absolute inset-x-0 inset-y-0.5 overflow-hidden rounded-sm border bg-muted">
                    <div
                        className={cn(
                            'score-fill h-full',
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
                className="mt-1 flex justify-end text-sm text-muted-foreground"
            >
                <span>{threshold}% to pass</span>
            </p>
        </div>
    );
}

// A teacher's note in the margin, in red pencil: Claude's one-line summary.
export function MarginNote({
    children,
    passed,
    className,
}: {
    children: ReactNode;
    passed: boolean;
    className?: string;
}) {
    return (
        <p
            className={cn(
                '-rotate-1 font-pencil text-xl leading-snug',
                passed ? 'text-grade-easy' : 'text-word-wrong',
                className,
            )}
        >
            {children}
        </p>
    );
}

// Claude's flag when what was said teaches a heresy, such as "Arianism: the
// Word made a lesser god." Written in red pencil and boxed, like a teacher
// circling something in the margin. It doesn't change the grade.
export function HeresyNote({
    children,
    className,
}: {
    children: ReactNode;
    className?: string;
}) {
    return (
        <p
            className={cn(
                'inline-block rotate-1 rounded-sm border-2 border-word-wrong px-3 py-1 font-pencil text-lg leading-snug text-word-wrong',
                className,
            )}
        >
            <span className="font-bold uppercase">Heresy!</span> {children}
        </p>
    );
}

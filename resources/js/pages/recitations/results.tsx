import { Head, Link } from '@inertiajs/react';
import { EsvNotice } from '@/components/esv-notice';
import { GradeBadge } from '@/components/grade-badge';
import type { Grade } from '@/components/grade-badge';
import { IndexCard } from '@/components/index-card';
import {
    MeaningNote,
    MeaningStamp,
    passedClauses,
    passedOnMeaning,
    strictnessLabels,
} from '@/components/meaning-note';
import type { Meaning } from '@/components/meaning-note';
import { ResultWords } from '@/components/recitation-words';
import type { DiffWord } from '@/components/recitation-words';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as library } from '@/routes/library';
import { create as recite } from '@/routes/recitations';

type Attempt = {
    label: string | null;
    accuracy: number;
    grade: Grade;
    errors: number;
    target_words: number;
    words: DiffWord[];
    next_due_on: string | null;
    strictness: string;
    meaning: Meaning | null;
};

type UnitAttempt = Attempt & { skipped: boolean; out_of_order: boolean };

export default function Results({
    is_esv,
    translation,
    passage,
    units,
    again,
}: {
    is_esv: boolean;
    translation: string | null;
    passage: Attempt | null;
    units: UnitAttempt[];
    again: ({ passage: number } | { units: number[] }) & {
        collection?: number;
    };
}) {
    return (
        <>
            <Head title="Results" />

            <div className="w-full space-y-6 p-4 sm:p-6">
                {passage && (
                    <section className="rounded-lg border bg-card p-4 sm:p-6">
                        <p className="font-reference text-sm text-muted-foreground">
                            {translation
                                ? `The whole passage · ${translation}`
                                : 'The whole passage'}
                        </p>
                        <div className="mt-1 flex flex-wrap items-baseline justify-between gap-3">
                            <h1 className="font-display text-3xl">
                                {passage.label}
                            </h1>
                            <span
                                className={cn(
                                    'font-pencil text-3xl leading-none',
                                    passage.errors === 0 ||
                                        passedOnMeaning(passage.meaning)
                                        ? 'text-grade-easy'
                                        : 'text-word-wrong',
                                )}
                            >
                                {score(passage)}
                            </span>
                        </div>
                        <div className="mt-3 space-y-2">
                            <Summary attempt={passage} />
                            <MeaningNote
                                meaning={passage.meaning}
                                words={passage.words}
                            />
                        </div>
                    </section>
                )}

                {!passage && <h1 className="sr-only">Results</h1>}

                {units.map((unit, index) => (
                    <div key={index} className="space-y-2">
                        {(unit.skipped || unit.out_of_order) && (
                            <p className="text-sm text-muted-foreground">
                                {unit.skipped
                                    ? 'This part was skipped.'
                                    : 'This part was recited out of order, which counts against the passage only.'}
                            </p>
                        )}
                        <IndexCard
                            reference={[
                                unit.label ?? 'Your recitation',
                                translation,
                            ]
                                .filter(Boolean)
                                .join(' · ')}
                            score={score(unit)}
                            perfect={
                                unit.errors === 0 ||
                                passedOnMeaning(unit.meaning)
                            }
                            footer={<Summary attempt={unit} />}
                        >
                            <ResultWords
                                words={unit.words}
                                paraphrased={passedClauses(unit.meaning)}
                            />
                        </IndexCard>
                        <MeaningNote
                            meaning={unit.meaning}
                            words={unit.words}
                        />
                    </div>
                ))}

                <div className="flex flex-wrap gap-3">
                    <Button asChild>
                        <Link href={recite({ query: again })}>
                            Recite again
                        </Link>
                    </Button>
                    <Button asChild variant="outline">
                        <Link href={dashboard()}>Back to today</Link>
                    </Button>
                </div>

                {is_esv && <EsvNotice />}
            </div>
        </>
    );
}

function Summary({ attempt }: { attempt: Attempt }) {
    return (
        <span className="flex flex-wrap items-center gap-x-3 gap-y-2 font-reference text-sm text-muted-foreground">
            <GradeBadge grade={attempt.grade} />
            <MeaningStamp meaning={attempt.meaning} />
            <span>
                {attempt.accuracy}% · {nextDue(attempt.next_due_on)} ·{' '}
                {strictnessLabels[attempt.strictness] ?? attempt.strictness}
            </span>
        </span>
    );
}

function score({ target_words, errors }: Attempt) {
    return `${Math.max(target_words - errors, 0)}/${target_words}`;
}

// Dates are calendar days, so parse them as local to avoid shifting by a day.
function nextDue(date: string | null) {
    if (date === null) {
        return 'not scheduled';
    }

    const formatted = new Date(`${date}T00:00:00`).toLocaleDateString(
        undefined,
        { month: 'short', day: 'numeric' },
    );

    return `next due ${formatted}`;
}

Results.layout = {
    breadcrumbs: [{ title: 'Library', href: library() }],
};

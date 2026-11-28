import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, ChevronRight } from 'lucide-react';
import { EsvNotice } from '@/components/esv-notice';
import { GradeBadge } from '@/components/grade-badge';
import type { Grade } from '@/components/grade-badge';
import {
    MeaningNote,
    MeaningStamp,
    passedClauses,
} from '@/components/meaning-note';
import type { Meaning } from '@/components/meaning-note';
import { ResultWords } from '@/components/recitation-words';
import type { DiffWord } from '@/components/recitation-words';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { formatDay } from '@/lib/dates';
import { unit as unitHistory } from '@/routes/history';
import { index } from '@/routes/progress';
import { create as recite } from '@/routes/recitations';

type Attempt = {
    id: number;
    practiced_on: string;
    accuracy: number;
    grade: Grade;
    errors: number;
    target_words: number;
    strictness: string;
    threshold: number;
    transcript: string | null;
    words: DiffWord[];
    meaning: Meaning | null;
};

type TroubleWord = { word: string; attempts: number; said: string | null };

type WeakUnit = { id: number; label: string; accuracy: number };

const CHART_ATTEMPTS = 30;

export default function History({
    kind,
    label,
    translation,
    is_esv,
    archived,
    next_due_on,
    recite: reciteQuery,
    attempts,
    trouble_words,
    weakest,
}: {
    kind: 'unit' | 'passage';
    label: string;
    translation: string | null;
    is_esv: boolean;
    archived: boolean;
    next_due_on: string | null;
    recite: { units: number[] } | { passage: number };
    attempts: Attempt[];
    trouble_words: TroubleWord[];
    weakest: WeakUnit[];
}) {
    return (
        <>
            <Head title={`${label} history`} />

            <div className="w-full space-y-8 p-4 sm:p-6">
                <div>
                    <Link
                        href={index()}
                        className="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
                    >
                        <ArrowLeft className="size-4" />
                        Progress
                    </Link>
                    <h1 className="mt-3 font-display text-4xl text-balance">
                        {label}
                    </h1>
                    <div className="mt-2 flex flex-wrap items-center justify-between gap-3">
                        <p className="font-reference text-sm text-muted-foreground">
                            {[
                                translation,
                                next_due_on
                                    ? `next due ${formatDay(next_due_on)}`
                                    : 'not scheduled yet',
                            ]
                                .filter(Boolean)
                                .join(' · ')}
                        </p>
                        {archived ? (
                            <span className="text-sm text-muted-foreground">
                                Archived
                            </span>
                        ) : (
                            <Button asChild variant="outline" size="sm">
                                <Link href={recite({ query: reciteQuery })}>
                                    Recite
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                {attempts.length > 0 && (
                    <section>
                        <h2 className="mb-2 font-semibold">
                            {kind === 'passage'
                                ? 'Whole-passage scores'
                                : 'Scores'}
                        </h2>
                        <ScoreChart attempts={attempts} />
                    </section>
                )}

                {trouble_words.length > 0 && (
                    <section>
                        <h2 className="mb-2 font-semibold">Trouble words</h2>
                        <ul className="divide-y rounded-lg border bg-card">
                            {trouble_words.map((trouble) => (
                                <li
                                    key={trouble.word}
                                    className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-4 py-2.5"
                                >
                                    <span className="font-scripture text-lg">
                                        {trouble.word}
                                        {trouble.said && (
                                            <span className="ml-2 font-pencil text-word-wrong">
                                                said “{trouble.said}”
                                            </span>
                                        )}
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        {trouble.attempts} recitations
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {weakest.length > 0 && (
                    <section>
                        <h2 className="mb-2 font-semibold">Weakest parts</h2>
                        <ul className="divide-y rounded-lg border bg-card">
                            {weakest.map((unit) => (
                                <li key={unit.id}>
                                    <Link
                                        href={unitHistory(unit.id)}
                                        className="flex items-baseline justify-between gap-4 px-4 py-2.5 hover:bg-accent"
                                    >
                                        <span className="min-w-0 font-medium">
                                            {unit.label}
                                        </span>
                                        <span className="text-sm text-muted-foreground tabular-nums">
                                            {unit.accuracy}%
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <section>
                    <h2 className="mb-2 font-semibold">Every recitation</h2>
                    {attempts.length === 0 ? (
                        <p className="rounded-lg border border-dashed p-6 text-center text-muted-foreground">
                            Nothing yet. Recite it once to start its history.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border bg-card">
                            {attempts.map((attempt) => (
                                <AttemptRow
                                    key={attempt.id}
                                    attempt={attempt}
                                />
                            ))}
                        </ul>
                    )}
                </section>

                {is_esv && <EsvNotice />}
            </div>
        </>
    );
}

function AttemptRow({ attempt }: { attempt: Attempt }) {
    return (
        <li>
            <Collapsible>
                <CollapsibleTrigger className="group flex w-full flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-3 text-left hover:bg-accent">
                    <span className="flex items-center gap-2">
                        <ChevronRight className="size-4 text-muted-foreground transition-transform group-data-[state=open]:rotate-90" />
                        {formatDay(attempt.practiced_on)}
                    </span>
                    <span className="flex items-center gap-3 text-sm text-muted-foreground tabular-nums">
                        {attempt.accuracy}%
                        <MeaningStamp meaning={attempt.meaning} />
                        <GradeBadge grade={attempt.grade} />
                    </span>
                </CollapsibleTrigger>
                <CollapsibleContent className="space-y-3 border-t px-4 py-4">
                    <p className="ruled-lines font-scripture text-xl/[2.7rem]">
                        <ResultWords
                            words={attempt.words}
                            paraphrased={passedClauses(attempt.meaning)}
                        />
                    </p>
                    <MeaningNote
                        meaning={attempt.meaning}
                        words={attempt.words}
                    />
                    <p className="text-sm text-muted-foreground">
                        <span className="capitalize">{attempt.strictness}</span>{' '}
                        · {attempt.threshold}% to pass ·{' '}
                        {Math.max(attempt.target_words - attempt.errors, 0)} of{' '}
                        {attempt.target_words} words
                    </p>
                    {attempt.transcript && (
                        <p className="text-sm">
                            <span className="font-medium">What you said: </span>
                            <span className="text-muted-foreground">
                                {attempt.transcript}
                            </span>
                        </p>
                    )}
                </CollapsibleContent>
            </Collapsible>
        </li>
    );
}

// The list below holds the same numbers, so it doubles as the chart's table view.
function ScoreChart({ attempts }: { attempts: Attempt[] }) {
    const shown = attempts.slice(0, CHART_ATTEMPTS).reverse();
    const threshold = attempts[0].threshold;

    return (
        <div className="rounded-lg border bg-card p-4">
            <div
                role="img"
                aria-label={`Accuracy over the last ${shown.length} recitations, oldest first. The latest was ${attempts[0].accuracy}%.`}
                className="relative h-28"
            >
                <div className="absolute inset-0 flex items-end gap-0.5">
                    {shown.map((attempt) => (
                        <Tooltip key={attempt.id}>
                            <TooltipTrigger asChild>
                                <span className="flex h-full max-w-6 flex-1 items-end">
                                    <span
                                        className="block w-full rounded-t-[4px] bg-primary"
                                        style={{
                                            height: `${Math.max(attempt.accuracy, 1)}%`,
                                        }}
                                    />
                                </span>
                            </TooltipTrigger>
                            <TooltipContent>
                                {formatDay(attempt.practiced_on)}:{' '}
                                {attempt.accuracy}%
                            </TooltipContent>
                        </Tooltip>
                    ))}
                </div>
                <div
                    className="pointer-events-none absolute inset-x-0 border-t border-dashed border-foreground/60"
                    style={{ bottom: `${threshold}%` }}
                />
            </div>
            <p className="mt-2 flex flex-wrap justify-between gap-2 text-xs text-muted-foreground">
                <span>Accuracy, oldest to newest</span>
                <span>Dashed line: {threshold}% to pass</span>
            </p>
        </div>
    );
}

History.layout = {
    breadcrumbs: [{ title: 'Progress', href: index() }],
};

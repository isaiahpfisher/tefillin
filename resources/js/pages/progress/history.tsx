import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, ChevronRight } from 'lucide-react';
import { EsvNotice } from '@/components/esv-notice';
import { GradeBadge } from '@/components/grade-badge';
import { Said } from '@/components/index-card';
import { ProgressGaps } from '@/components/progress-gaps';
import type { Gap } from '@/components/progress-gaps';
import { ResultWords } from '@/components/recitation-words';
import {
    HeresyNote,
    MarginNote,
    MarkKey,
    Notes,
    WhatYouSaid,
} from '@/components/result-feedback';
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
import { formatDate, formatDay, spanOfDays } from '@/lib/dates';
import { toMarks } from '@/lib/marks';
import type { UnitResult } from '@/pages/recitations/results';
import { index } from '@/routes/progress';
import { create as recite } from '@/routes/recitations';

// Whether it moved the schedule: a second recitation the same day doesn't.
type Attempt = UnitResult & { counted: boolean };

type TroubleWord = { word: string; attempts: number; said: string | null };

const CHART_ATTEMPTS = 30;

export default function History({
    label,
    prompt,
    translation,
    is_esv,
    archived,
    next_due_on,
    unit_id,
    attempts,
    trouble_words,
    gaps,
    next_due_in,
}: {
    label: string;
    prompt: string | null;
    translation: string | null;
    is_esv: boolean;
    archived: boolean;
    next_due_on: string | null;
    unit_id: number;
    attempts: Attempt[];
    trouble_words: TroubleWord[];
    gaps: Gap[];
    /** Days from today until it's due; 0 if it's due or overdue. */
    next_due_in: number | null;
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
                    <h1 className="mt-3 font-display text-4xl text-pretty">
                        {label}
                    </h1>
                    {prompt && prompt !== label && (
                        <p className="mt-1 text-muted-foreground">{prompt}</p>
                    )}
                    <div className="mt-2 flex flex-wrap items-center justify-between gap-3">
                        <p className="text-sm text-muted-foreground">
                            {translation && (
                                <>
                                    <span className="font-reference">
                                        {translation}
                                    </span>
                                    {' · '}
                                </>
                            )}
                            {next_due_on !== null && next_due_in !== null ? (
                                <span title={formatDate(next_due_on)}>
                                    {backIn(next_due_in)}
                                </span>
                            ) : (
                                'not scheduled yet'
                            )}
                        </p>
                        {archived ? (
                            <span className="text-sm text-muted-foreground">
                                No longer in your library
                            </span>
                        ) : (
                            <Button asChild variant="outline" size="sm">
                                <Link
                                    href={recite({
                                        query: { units: [unit_id] },
                                    })}
                                >
                                    Recite
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                {next_due_on !== null &&
                    next_due_in !== null &&
                    (gaps.length > 0 ? (
                        <section aria-labelledby="gaps-title">
                            <h2 id="gaps-title" className="mb-2 font-semibold">
                                Gaps between reviews
                            </h2>
                            <ProgressGaps
                                gaps={gaps}
                                nextDueIn={next_due_in}
                                nextDueOn={next_due_on}
                            />
                        </section>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            Next review:{' '}
                            <span
                                className="text-foreground"
                                title={formatDate(next_due_on)}
                            >
                                {next_due_in === 0
                                    ? 'Today'
                                    : next_due_in === 1
                                      ? 'Tomorrow'
                                      : `In ${spanOfDays(next_due_in)}`}
                            </span>
                            . The gaps between reviews show here once it has
                            come back.
                        </p>
                    ))}

                {attempts.length > 0 && (
                    <section>
                        <h2 className="mb-2 font-semibold">Scores</h2>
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
                                            <span className="ml-2 font-sans text-sm text-muted-foreground">
                                                you said{' '}
                                                <Said className="text-base">
                                                    {trouble.said}
                                                </Said>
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
                                    key={attempt.attempt_id}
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

/** "due today", "back tomorrow", "back in 3 weeks" */
function backIn(days: number) {
    if (days <= 0) {
        return 'due today';
    }

    return days === 1 ? 'back tomorrow' : `back in ${spanOfDays(days)}`;
}

function AttemptRow({ attempt }: { attempt: Attempt }) {
    const placed =
        attempt.text === null
            ? null
            : toMarks(attempt.text, attempt.notes, attempt.hinted);
    const passed = attempt.grade !== 'again';

    return (
        <li>
            <Collapsible>
                <CollapsibleTrigger className="group flex w-full flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-3 text-left hover:bg-accent">
                    <span className="flex min-w-0 items-center gap-2">
                        <ChevronRight className="size-4 shrink-0 text-muted-foreground transition-transform group-data-[state=open]:rotate-90" />
                        <span className="whitespace-nowrap">
                            {formatDay(attempt.practiced_on)}
                        </span>
                        {attempt.summary && (
                            <span className="truncate text-sm text-muted-foreground">
                                {attempt.summary}
                            </span>
                        )}
                    </span>
                    <span className="flex items-center gap-3 text-sm text-muted-foreground tabular-nums">
                        {!attempt.counted && (
                            <span
                                title="Recited again the same day, so it didn’t move the schedule."
                                className="rounded-sm border border-dashed px-1.5 py-0.5 text-xs"
                            >
                                Practice
                                <span className="sr-only">
                                    , didn’t move the schedule
                                </span>
                            </span>
                        )}
                        {attempt.score}%
                        <GradeBadge grade={attempt.grade} />
                    </span>
                </CollapsibleTrigger>
                <CollapsibleContent className="space-y-3 border-t px-4 py-4">
                    {attempt.summary && (
                        <MarginNote passed={passed} className="text-lg">
                            {attempt.summary}
                        </MarginNote>
                    )}
                    {attempt.heresy && (
                        <div>
                            <HeresyNote>{attempt.heresy}</HeresyNote>
                        </div>
                    )}
                    {placed ? (
                        <p className="ruled-lines ruled-lines-marked font-scripture text-xl/[3.25rem]">
                            <ResultWords marks={placed.marks} />
                        </p>
                    ) : (
                        <WhatYouSaid
                            said={attempt.said}
                            notes={attempt.notes}
                        />
                    )}
                    <MarkKey notes={attempt.notes} hinted={attempt.hinted} />
                    <Notes
                        text={attempt.text}
                        notes={attempt.notes}
                        hinted={attempt.hinted}
                    />
                    <p className="text-sm text-muted-foreground">
                        {attempt.threshold}% to pass
                    </p>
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
                aria-label={`Accuracy over the last ${shown.length} recitations, oldest first. The latest was ${attempts[0].score}%.`}
                className="relative h-28"
            >
                <div className="absolute inset-0 flex items-end gap-0.5">
                    {shown.map((attempt) => (
                        <Tooltip key={attempt.attempt_id}>
                            <TooltipTrigger asChild>
                                <span className="flex h-full max-w-6 flex-1 items-end">
                                    <span
                                        className="block w-full rounded-t-[4px] bg-primary"
                                        style={{
                                            height: `${Math.max(attempt.score, 1)}%`,
                                        }}
                                    />
                                </span>
                            </TooltipTrigger>
                            <TooltipContent>
                                {formatDay(attempt.practiced_on)}:{' '}
                                {attempt.score}%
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

import { Head, Link } from '@inertiajs/react';
import { EsvNotice } from '@/components/esv-notice';
import { GradeBadge } from '@/components/grade-badge';
import type { Grade } from '@/components/grade-badge';
import { IndexCard } from '@/components/index-card';
import { ResultWords } from '@/components/recitation-words';
import {
    MarginNote,
    MarkKey,
    Notes,
    ScoreBar,
    WhatYouSaid,
} from '@/components/result-feedback';
import { Button } from '@/components/ui/button';
import { useCountUp } from '@/hooks/use-count-up';
import { formatDate } from '@/lib/dates';
import { toMarks } from '@/lib/marks';
import type { Note } from '@/lib/marks';
import { cn, withTranslation } from '@/lib/utils';
import { dashboard } from '@/routes';
import { create as recite } from '@/routes/recitations';

export type UnitResult = {
    attempt_id: number;
    unit_id: number | null;
    label: string;
    /** A card's question. */
    prompt: string | null;
    /** Null if the ESV text couldn't be loaded. */
    text: string | null;
    said: string;
    score: number;
    grade: Grade;
    threshold: number;
    summary: string | null;
    notes: Note[];
    hinted: string[];
    practiced_on: string;
    next_due_on: string | null;
};

type Next = { title: string; detail: string; query: { units: number[] } };

type Grading = { mode: 'verbatim' | 'meaning'; label: string };

function headline(grade: Grade, mode: Grading['mode']) {
    return {
        easy:
            mode === 'meaning' ? 'All of it, in your words.' : 'Word for word.',
        good: 'Nearly perfect.',
        hard: 'Passed, with a few slips.',
        again: 'Not there yet.',
    }[grade];
}

export default function Results({
    title,
    is_esv,
    translation,
    source,
    threshold,
    grading,
    score,
    grade,
    units,
    unanswered,
    next,
    remaining,
    again,
    back,
}: {
    title: string;
    is_esv: boolean;
    translation: string | null;
    source: string | null;
    threshold: number;
    grading: Grading;
    score: number;
    grade: Grade;
    units: Array<UnitResult & { skipped: boolean }>;
    unanswered: number;
    next: Next | null;
    remaining: number;
    again: { units: number[] };
    back: { label: string; url: string };
}) {
    const cards = units.some((unit) => unit.prompt !== null);
    const single = units.length === 1 ? units[0] : null;
    const passed = grade !== 'again';
    const rounded = Math.round(score);
    const notes = units.flatMap((unit) => unit.notes);
    const hinted = units.flatMap((unit) => unit.hinted);
    const passedCount = units.filter((unit) => unit.grade !== 'again').length;

    return (
        <>
            <Head title={`Results: ${title}`} />

            <div className="w-full space-y-8 p-4 sm:p-6">
                <section className="space-y-5 rounded-lg border bg-card p-5 sm:p-7">
                    <div className="flex items-start justify-between gap-6">
                        <div className="min-w-0">
                            <p className="font-reference text-sm text-muted-foreground">
                                {withTranslation(
                                    cards && source ? source : title,
                                    translation,
                                )}
                            </p>
                            <h1 className="mt-1 font-display text-3xl text-pretty sm:text-4xl">
                                {cards && units.length > 1
                                    ? `${passedCount} of ${units.length} cards passed.`
                                    : headline(grade, grading.mode)}
                            </h1>
                            {single?.summary && (
                                <MarginNote passed={passed} className="mt-3">
                                    {single.summary}
                                </MarginNote>
                            )}
                        </div>
                        <ScoreStamp score={rounded} passed={passed} />
                    </div>

                    <ScoreBar
                        score={rounded}
                        threshold={threshold}
                        passed={passed}
                    />

                    <div className="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-muted-foreground">
                        <GradeBadge grade={grade} />
                        <span>{nextReview(units)}</span>
                        <span>Graded: {grading.label}</span>
                    </div>

                    <MarkKey notes={notes} hinted={hinted} />
                </section>

                {units.length > 1 && <Strip units={units} cards={cards} />}

                {unanswered > 0 && (
                    <p className="text-muted-foreground">
                        You stopped early. The {unanswered}{' '}
                        {unanswered === 1 ? 'card' : 'cards'} you didn’t answer{' '}
                        {unanswered === 1 ? 'wasn’t' : 'weren’t'} graded, so{' '}
                        {unanswered === 1
                            ? 'its schedule hasn’t'
                            : 'their schedules haven’t'}{' '}
                        changed.
                    </p>
                )}

                {cards ? (
                    units.map((unit, index) => (
                        <CardResult
                            key={unit.attempt_id}
                            unit={unit}
                            reference={
                                units.length > 1
                                    ? `Card ${index + 1} of ${units.length}`
                                    : withTranslation(
                                          source ?? title,
                                          translation,
                                      )
                            }
                            id={anchor(index)}
                        />
                    ))
                ) : (
                    <TextResult
                        units={units}
                        reference={withTranslation(title, translation)}
                    />
                )}

                <Actions
                    next={next}
                    again={again}
                    back={back}
                    remaining={remaining}
                />

                {is_esv && <EsvNotice />}
            </div>
        </>
    );
}

// The score in red pencil, pressed onto the page like a teacher's mark. It
// counts up once, unless the user prefers less motion.
function ScoreStamp({ score, passed }: { score: number; passed: boolean }) {
    const shown = useCountUp(score);

    return (
        <p
            aria-label={`Score ${score}%`}
            className={cn(
                'stamp shrink-0 font-pencil text-6xl leading-none tabular-nums sm:text-7xl',
                passed ? 'text-grade-easy' : 'text-word-wrong',
            )}
        >
            <span aria-hidden="true">
                {shown}
                <span className="text-3xl sm:text-4xl">%</span>
            </span>
        </p>
    );
}

// Every verse or card at a glance, each linking to its marks.
function Strip({
    units,
    cards,
}: {
    units: Array<UnitResult & { skipped: boolean }>;
    cards: boolean;
}) {
    return (
        <nav aria-label={cards ? 'Each card' : 'Each verse'}>
            <ol className="flex flex-wrap gap-1.5">
                {units.map((unit, index) => (
                    <li key={unit.attempt_id}>
                        <a
                            href={`#${anchor(index)}`}
                            title={unit.summary ?? undefined}
                            className={cn(
                                'flex min-w-14 flex-col items-center rounded-sm border bg-card px-2 py-1.5 transition-colors hover:bg-accent',
                                unit.grade === 'again' &&
                                    'border-word-wrong/60',
                            )}
                        >
                            <span className="text-xs text-muted-foreground">
                                {cards ? index + 1 : short(unit.label)}
                            </span>
                            <span
                                className={cn(
                                    'font-pencil text-lg leading-tight tabular-nums',
                                    unit.grade === 'again'
                                        ? 'text-word-wrong'
                                        : 'text-grade-easy',
                                )}
                            >
                                {unit.skipped ? '—' : unit.score}
                            </span>
                            <span className="sr-only">
                                {unit.skipped
                                    ? 'skipped'
                                    : `${unit.score}%, ${unit.grade}`}
                            </span>
                        </a>
                    </li>
                ))}
            </ol>
        </nav>
    );
}

// Verses, or lines of a creed, read as one text on one card, numbered.
function TextResult({
    units,
    reference,
}: {
    units: Array<UnitResult & { skipped: boolean }>;
    reference: string;
}) {
    const several = units.length > 1;
    const placed = units.map((unit) =>
        unit.text === null ? null : toMarks(unit.text, unit.notes, unit.hinted),
    );
    const said = units
        .map((unit) => unit.said)
        .filter(Boolean)
        .join(' ');

    return (
        <section className="space-y-6">
            <IndexCard
                reference={reference}
                marked
                footer={
                    <div className="w-full font-sans text-base text-foreground">
                        <WhatYouSaid
                            said={said}
                            notes={units.flatMap((unit) => unit.notes)}
                        />
                    </div>
                }
            >
                {units.map((unit, index) => {
                    const marks = placed[index];

                    return (
                        <span
                            key={unit.attempt_id}
                            id={anchor(index)}
                            className="scroll-mt-24"
                        >
                            {several && (
                                <sup className="mr-1 font-sans text-xs font-semibold text-muted-foreground">
                                    {short(unit.label)}
                                </sup>
                            )}
                            {marks ? (
                                <ResultWords marks={marks.marks} />
                            ) : (
                                <span className="font-sans text-base text-muted-foreground">
                                    This text couldn’t be loaded, but the notes
                                    below show what differed.
                                </span>
                            )}{' '}
                        </span>
                    );
                })}
            </IndexCard>

            <div className="space-y-5">
                {units.map((unit) => {
                    if (unit.notes.length === 0) {
                        return null;
                    }

                    return (
                        <div key={unit.attempt_id} className="space-y-1">
                            {several && (
                                <div className="flex flex-wrap items-baseline justify-between gap-x-4">
                                    <h2 className="font-semibold">
                                        {unit.label}
                                    </h2>
                                    <span className="text-sm text-muted-foreground tabular-nums">
                                        {unit.skipped
                                            ? 'Skipped'
                                            : `${unit.score}%`}
                                    </span>
                                </div>
                            )}
                            {several && unit.summary && (
                                <MarginNote
                                    passed={unit.grade !== 'again'}
                                    className="text-lg"
                                >
                                    {unit.summary}
                                </MarginNote>
                            )}
                            <Notes notes={unit.notes} />
                        </div>
                    );
                })}
            </div>
        </section>
    );
}

function CardResult({
    unit,
    reference,
    id,
}: {
    unit: UnitResult & { skipped: boolean };
    reference: string;
    id: string;
}) {
    const placed =
        unit.text === null ? null : toMarks(unit.text, unit.notes, unit.hinted);
    const passed = unit.grade !== 'again';

    return (
        <div id={id} className="scroll-mt-24 space-y-2">
            <IndexCard
                reference={reference}
                prompt={unit.prompt && <h2>{unit.prompt}</h2>}
                score={unit.skipped ? undefined : `${unit.score}%`}
                passed={passed}
                marked
                footer={
                    <div className="w-full space-y-3 font-sans text-base text-foreground">
                        {unit.summary && (
                            <MarginNote passed={passed} className="text-lg">
                                {unit.summary}
                            </MarginNote>
                        )}
                        {unit.skipped ? (
                            <p className="text-sm text-muted-foreground">
                                You didn’t answer this card.
                            </p>
                        ) : (
                            <WhatYouSaid said={unit.said} notes={unit.notes} />
                        )}
                        <Notes notes={unit.notes} />
                    </div>
                }
            >
                {placed ? (
                    <ResultWords marks={placed.marks} />
                ) : (
                    <span className="font-sans text-base text-muted-foreground">
                        This text couldn’t be loaded, but the notes below show
                        what differed.
                    </span>
                )}
            </IndexCard>
        </div>
    );
}

function Actions({
    next,
    again,
    back,
    remaining,
}: {
    next: Next | null;
    again: { units: number[] };
    back: { label: string; url: string };
    remaining: number;
}) {
    return (
        <div className="flex flex-wrap items-center gap-3">
            {next && (
                <Button asChild>
                    <Link href={recite({ query: { ...next.query, start: 1 } })}>
                        Next: {next.title}
                    </Link>
                </Button>
            )}
            <Button asChild variant={next ? 'outline' : 'default'}>
                <Link href={recite({ query: again })}>Recite again</Link>
            </Button>
            <Button asChild variant="ghost">
                <Link href={next ? dashboard() : back.url}>
                    {next ? 'Back to today' : back.label}
                </Link>
            </Button>
            {remaining > 0 && (
                <span className="text-sm text-muted-foreground">
                    {remaining} still due today
                </span>
            )}
        </div>
    );
}

function nextReview(units: UnitResult[]) {
    const dates = units
        .map((unit) => unit.next_due_on)
        .filter((date): date is string => date !== null)
        .sort();

    if (dates.length === 0) {
        return 'Not scheduled';
    }

    return dates[0] === dates[dates.length - 1]
        ? `Next review ${formatDate(dates[0])}`
        : `Next reviews from ${formatDate(dates[0])}`;
}

// "Psalm 23:4" → "4"; "Questions 1–10, card 3" → "3".
function short(label: string) {
    const match = /(\d+)\s*$/.exec(label);

    return match ? match[1] : label;
}

function anchor(index: number) {
    return `part-${index + 1}`;
}

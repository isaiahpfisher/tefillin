import { Head, Link } from '@inertiajs/react';
import { EsvNotice } from '@/components/esv-notice';
import { GradeBadge } from '@/components/grade-badge';
import type { Grade } from '@/components/grade-badge';
import { IndexCard } from '@/components/index-card';
import { ResultWords } from '@/components/recitation-words';
import {
    HeresyNote,
    MarginNote,
    MarkKey,
    Notes,
    ScoreBar,
    WhatYouSaid,
} from '@/components/result-feedback';
import { ResultTabs } from '@/components/results-tabs';
import { Button } from '@/components/ui/button';
import { useCountUp } from '@/hooks/use-count-up';
import { daysBetween, practiceToday, spanOfDays } from '@/lib/dates';
import { toMarks } from '@/lib/marks';
import type { Note } from '@/lib/marks';
import { cn, withTranslation } from '@/lib/utils';
import { dashboard } from '@/routes';
import { show as learn } from '@/routes/learn';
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
    /** The heresy Claude heard, when graded for meaning. */
    heresy: string | null;
    notes: Note[];
    hinted: string[];
    practiced_on: string;
    next_due_on: string | null;
    /** False for a second recitation the same day, which left the schedule alone. */
    counted: boolean;
    /** Days between reviews before this recitation; null on the first. */
    interval_before: number | null;
    /** Days until the next review. */
    interval_after: number | null;
};

type Result = UnitResult & { skipped: boolean };

/** The next thing in today's plan: a review, or a new verse or card to learn. */
type Next = {
    key: string;
    title: string;
    detail: string;
    kind: string;
    count: number;
    query: { units: number[] };
};

type Grading = { mode: 'verbatim' | 'meaning'; label: string };

function headline(grade: Grade, mode: Grading['mode']) {
    const perfect =
        mode === 'meaning' ? 'All of it, in your words.' : 'Word for word.';

    return {
        easy: perfect,
        good: perfect,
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
    units: Result[];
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
    const passedCount = units.filter((unit) => unit.grade !== 'again').length;
    const schedule = single ? scheduleLine(single) : scheduleSummary(units);
    const missed =
        grade === 'again' || units.some((unit) => unit.grade === 'again');

    return (
        <>
            <Head title={`Results: ${title}`} />

            <div className="w-full space-y-8 p-4 sm:p-6">
                <div className="space-y-4">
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
                                <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-muted-foreground">
                                    <GradeBadge grade={grade} />
                                    {schedule && (
                                        <span className="text-foreground">
                                            {schedule}
                                        </span>
                                    )}
                                    <span>Graded: {grading.label}</span>
                                </div>
                                {single?.summary && (
                                    <MarginNote
                                        passed={passed}
                                        className="mt-3"
                                    >
                                        {single.summary}
                                    </MarginNote>
                                )}
                                {single?.heresy && (
                                    <HeresyNote className="mt-3">
                                        {single.heresy}
                                    </HeresyNote>
                                )}
                            </div>
                            <ScoreStamp score={rounded} passed={passed} />
                        </div>

                        <ScoreBar
                            score={rounded}
                            threshold={threshold}
                            passed={passed}
                        />
                    </section>

                    <Actions
                        next={next}
                        again={again}
                        remaining={remaining}
                        learnAgain={missed}
                    />
                </div>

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
                    single ? (
                        <CardResult
                            unit={single}
                            reference={withTranslation(
                                source ?? title,
                                translation,
                            )}
                        />
                    ) : (
                        <ResultTabs
                            label="Each card"
                            items={units}
                            className="space-y-4"
                            tab={(unit, index) => (
                                <UnitTab
                                    unit={unit}
                                    name={`Card ${index + 1}`}
                                />
                            )}
                            panel={(unit, index) => (
                                <CardResult
                                    unit={unit}
                                    reference={`Card ${index + 1} of ${units.length}`}
                                    several
                                />
                            )}
                        />
                    )
                ) : (
                    <TextResult
                        units={units}
                        reference={withTranslation(title, translation)}
                    />
                )}

                <Button asChild variant="ghost" className="-ml-3">
                    <Link href={back.url}>Back to {back.label}</Link>
                </Button>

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

// What's next, right under the score: today's next item, the same again, or
// learning it again after a miss.
function Actions({
    next,
    again,
    remaining,
    learnAgain,
}: {
    next: Next | null;
    again: { units: number[] };
    remaining: number;
    learnAgain: boolean;
}) {
    const done = next === null && remaining === 0;

    return (
        <div className="space-y-3">
            {done && (
                <p className="font-medium text-grade-easy">
                    That’s everything for today.
                </p>
            )}
            <div className="flex flex-wrap items-center gap-3">
                {next ? (
                    <Button asChild>
                        {next.kind === 'learn' ? (
                            <Link
                                href={learn({
                                    query: { units: next.query.units },
                                })}
                            >
                                Next: learn {next.title}
                            </Link>
                        ) : (
                            <Link
                                href={recite({
                                    query: { ...next.query, start: 1 },
                                })}
                            >
                                Next: {next.title}
                            </Link>
                        )}
                    </Button>
                ) : (
                    <Button asChild>
                        <Link href={dashboard()}>Back to today</Link>
                    </Button>
                )}
                <Button asChild variant="outline">
                    <Link href={recite({ query: again })}>Recite again</Link>
                </Button>
                {learnAgain && (
                    <Button asChild variant="ghost">
                        <Link href={learn({ query: again })}>
                            Learn it again
                        </Link>
                    </Button>
                )}
                {next && (
                    <Button asChild variant="ghost">
                        <Link href={dashboard()}>Back to today</Link>
                    </Button>
                )}
                {remaining > 0 && (
                    <span className="text-sm text-muted-foreground">
                        {remaining} left for today
                    </span>
                )}
            </div>
        </div>
    );
}

// A tab for one verse or card: its name and its score in pencil.
function UnitTab({ unit, name }: { unit: Result; name: string }) {
    return (
        <>
            <span>{name}</span>
            <span
                aria-hidden="true"
                className={cn(
                    'font-pencil text-lg leading-none font-normal tabular-nums',
                    unit.grade === 'again'
                        ? 'text-word-wrong'
                        : 'text-grade-easy',
                )}
            >
                {unit.skipped ? '—' : unit.score}
            </span>
            <span className="sr-only">
                {unit.skipped
                    ? ', not answered'
                    : `, ${unit.score}%, ${unit.grade}`}
            </span>
        </>
    );
}

// Verses, or lines of a creed, read as one text on one card, numbered. Each
// verse's notes are a tab below it.
function TextResult({
    units,
    reference,
}: {
    units: Result[];
    reference: string;
}) {
    const several = units.length > 1;
    const notes = units.flatMap((unit) => unit.notes);
    const said = units
        .map((unit) => unit.said)
        .filter(Boolean)
        .join(' ');

    return (
        <section className="space-y-4">
            <MarkKey
                notes={notes}
                hinted={units.flatMap((unit) => unit.hinted)}
            />
            <IndexCard
                reference={reference}
                marked
                footer={
                    <div className="w-full space-y-3 font-sans text-base text-foreground">
                        {units.some((unit) => unit.text === null) && (
                            <WhatYouSaid said={said} notes={notes} />
                        )}
                        {several ? (
                            <ResultTabs
                                label={
                                    units.every((unit) => isVerse(unit.label))
                                        ? 'Each verse'
                                        : 'Each part'
                                }
                                items={units}
                                className="space-y-3 border-t pt-3"
                                panelClassName="space-y-3"
                                tab={(unit, index) => (
                                    <UnitTab
                                        unit={unit}
                                        name={partName(unit.label, index)}
                                    />
                                )}
                                panel={(unit) => (
                                    <>
                                        <UnitSchedule unit={unit} />
                                        <Feedback unit={unit} />
                                    </>
                                )}
                            />
                        ) : (
                            <Feedback unit={units[0]} />
                        )}
                    </div>
                }
            >
                {units.map((unit) => {
                    const marks =
                        unit.text === null
                            ? null
                            : toMarks(unit.text, unit.notes, unit.hinted);

                    return (
                        <span key={unit.attempt_id}>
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
        </section>
    );
}

// One card, marked, with everything about it inside: its grade and when it's
// back, the margin note, what was said, and the notes.
function CardResult({
    unit,
    reference,
    several = false,
}: {
    unit: Result;
    reference: string;
    /** One of several cards, so its own grade and schedule are shown. */
    several?: boolean;
}) {
    const placed =
        unit.text === null ? null : toMarks(unit.text, unit.notes, unit.hinted);

    return (
        <div className="space-y-4">
            <MarkKey notes={unit.notes} hinted={unit.hinted} />
            <IndexCard
                reference={reference}
                prompt={unit.prompt && <h2>{unit.prompt}</h2>}
                score={unit.skipped ? undefined : `${unit.score}%`}
                passed={unit.grade !== 'again'}
                marked
                footer={
                    <div className="w-full space-y-3 font-sans text-base text-foreground">
                        {several && <UnitSchedule unit={unit} />}
                        {unit.skipped ? (
                            <p className="text-sm text-muted-foreground">
                                You didn’t answer this card.
                            </p>
                        ) : (
                            !placed && (
                                <WhatYouSaid
                                    said={unit.said}
                                    notes={unit.notes}
                                />
                            )
                        )}
                        <Feedback unit={unit} />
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

// One verse or card's grade, when it's back, and Claude's note on it.
function UnitSchedule({ unit }: { unit: Result }) {
    const line = scheduleLine(unit);

    return (
        <>
            <div className="flex flex-wrap items-center gap-x-3 gap-y-2 text-sm">
                <GradeBadge grade={unit.grade} />
                {line && <span>{line}</span>}
            </div>
            {unit.summary && (
                <MarginNote passed={unit.grade !== 'again'} className="text-lg">
                    {unit.summary}
                </MarginNote>
            )}
            {unit.heresy && <HeresyNote>{unit.heresy}</HeresyNote>}
        </>
    );
}

// The notes on a verse or card, or a word that it was all there.
function Feedback({ unit }: { unit: Result }) {
    if (unit.notes.length > 0) {
        return (
            <Notes text={unit.text} notes={unit.notes} hinted={unit.hinted} />
        );
    }

    if (unit.skipped || unit.grade === 'again') {
        return null;
    }

    const hints = unit.hinted.length;

    return (
        <p className="border-t pt-3 text-sm font-medium text-grade-easy">
            {hints === 0
                ? 'Every word right.'
                : `Every word right, with ${hints} ${hints === 1 ? 'hint' : 'hints'}.`}
        </p>
    );
}

// "Back tomorrow", "Back in 3 weeks".
function backIn(days: number) {
    if (days <= 0) {
        return 'Back today';
    }

    return days === 1 ? 'Back tomorrow' : `Back in ${spanOfDays(days)}`;
}

function daysUntilDue(unit: UnitResult) {
    return unit.next_due_on === null
        ? null
        : daysBetween(practiceToday(), unit.next_due_on);
}

/**
 * What this recitation did to a verse or card's schedule (§3.2): "Back in 19
 * days · was 8 days", "Back tomorrow, so it sticks" after a miss, or nothing
 * changed for a second recitation the same day.
 */
function scheduleLine(unit: UnitResult): string | null {
    if (!unit.counted) {
        const days = daysUntilDue(unit) ?? unit.interval_after;

        if (days === null) {
            return 'Practice only: the schedule didn’t change';
        }

        return days <= 0
            ? 'Practice only: still due today'
            : `Practice only: still ${backIn(days).toLowerCase()}`;
    }

    const after = unit.interval_after ?? daysUntilDue(unit);

    if (after === null) {
        return null;
    }

    if (unit.grade === 'again') {
        return `${backIn(after)}, so it sticks`;
    }

    return unit.interval_before === null
        ? backIn(after)
        : `${backIn(after)} · was ${spanOfDays(unit.interval_before)}`;
}

/** For several verses or cards: "Back in 1 day to 3 weeks". */
function scheduleSummary(units: UnitResult[]): string | null {
    const counted = units.filter((unit) => unit.counted);

    if (counted.length === 0) {
        return units.length > 0
            ? 'Practice only: the schedule didn’t change'
            : null;
    }

    const days = counted
        .map((unit) => unit.interval_after ?? daysUntilDue(unit))
        .filter((day): day is number => day !== null)
        .map((day) => Math.max(1, day));

    if (days.length === 0) {
        return null;
    }

    const soonest = Math.min(...days);
    const latest = Math.max(...days);

    if (counted.every((unit) => unit.grade === 'again')) {
        return `${backIn(soonest)}, so it sticks`;
    }

    if (spanOfDays(soonest) === spanOfDays(latest)) {
        return backIn(latest);
    }

    return `Back in ${spanOfDays(soonest)} to ${spanOfDays(latest)}`;
}

function isVerse(label: string) {
    return /\d+:\d+\s*$/.test(label);
}

// "Verse 4" for "Psalm 23:4"; "Card 3" for "Apostles’ Creed, card 3".
function partName(label: string, index: number) {
    const number = /(\d+)\s*$/.exec(label)?.[1] ?? String(index + 1);

    return isVerse(label) ? `Verse ${number}` : `Card ${number}`;
}

// "Psalm 23:4" → "4"; "Questions 1–10, card 3" → "3".
function short(label: string) {
    const match = /(\d+)\s*$/.exec(label);

    return match ? match[1] : label;
}

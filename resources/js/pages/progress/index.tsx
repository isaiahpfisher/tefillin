import { Head, Link } from '@inertiajs/react';
import { ArrowRight, Check, ChevronDown, Flame } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { EsvNotice } from '@/components/esv-notice';
import { GradeBadge } from '@/components/grade-badge';
import type { Grade } from '@/components/grade-badge';
import Heading from '@/components/heading';
import { MemoryBar, progressText } from '@/components/memory-bar';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useCountUp } from '@/hooks/use-count-up';
import { formatDate, formatDay } from '@/lib/dates';
import { cn, withTranslation } from '@/lib/utils';
import { add } from '@/routes/library';
import { unit as unitHistory } from '@/routes/history';

type CalendarDay = { date: string; count: number | null };

const BOX_ROWS = 8;

type CellState = 'new' | 'learning' | 'memorized';

type BoxGroup = {
    label: string;
    detail: string;
    url: string;
    cells: CellState[];
};

type Milestone = {
    key: string;
    title: string;
    detail: string;
    current: number;
    target: number;
};

type WeekScore = { week: string; average: number | null; count: number };

type Improved = {
    item_id: number;
    label: string;
    first: number;
    latest: number;
};

type Trouble = {
    item_id: number;
    label: string;
    translation: string | null;
    word: string;
    said: string | null;
    attempts: number;
};

type RecentAttempt = {
    id: number;
    item_id: number;
    label: string;
    practiced_on: string;
    accuracy: number;
    grade: Grade;
};

type Props = {
    memorized: number;
    learning: number;
    new: number;
    total_units: number;
    words: number;
    streak: number;
    longest_streak: number;
    threshold: number;
    week: { date: string; count: number }[];
    calendar: CalendarDay[];
    recent: RecentAttempt[];
    box: BoxGroup[];
    milestones: Milestone[];
    weekly_scores: WeekScore[];
    improved: Improved[];
    trouble: Trouble[];
};

export default function Progress(props: Props) {
    const { calendar, streak, trouble } = props;
    const practicedToday =
        (calendar.findLast((day) => day.count !== null)?.count ?? 0) > 0;

    return (
        <>
            <Head title="Progress" />

            <div className="w-full space-y-10 p-4 sm:p-6">
                <Heading
                    title="Progress"
                    description={streakMessage(streak, practicedToday)}
                />

                <Hero {...props} />

                <div className="grid gap-4 md:grid-cols-2">
                    <Streak
                        streak={streak}
                        longest={props.longest_streak}
                        days={calendar.filter((day) => day.count !== null)}
                    />
                    <ComingUp days={props.week} />
                </div>

                <Milestones milestones={props.milestones} />

                <MemoryBox groups={props.box} />

                <div className="grid gap-4 md:grid-cols-2">
                    <Scores
                        weeks={props.weekly_scores}
                        threshold={props.threshold}
                    />
                    <Changes
                        improved={props.improved}
                        trouble={trouble}
                        threshold={props.threshold}
                    />
                </div>

                <section className="space-y-3">
                    <h2 className="font-display text-2xl">Practice</h2>
                    <PracticeCalendar days={calendar} />
                </section>

                <Recent attempts={props.recent} threshold={props.threshold} />

                {trouble.some((word) => word.translation === 'ESV') && (
                    <EsvNotice />
                )}
            </div>
        </>
    );
}

function streakMessage(streak: number, practicedToday: boolean) {
    if (practicedToday) {
        return streak > 1
            ? `You’ve practiced today. That’s ${streak} days running.`
            : 'You’ve practiced today.';
    }

    return streak > 0
        ? `Recite something today to make it ${streak + 1} days running.`
        : 'Recite something today to start a streak.';
}

// The number that matters most: how much is memorized.
function Hero({ words, memorized, learning, new: fresh, total_units }: Props) {
    const shown = useCountUp(words);
    const progress = {
        items: total_units,
        new: fresh,
        learning,
        memorized,
        due: 0,
    };

    return (
        <section
            aria-labelledby="hero-title"
            className="grid gap-6 rounded-lg border bg-card p-5 sm:grid-cols-[1fr_auto] sm:items-end sm:p-6"
        >
            <div className="min-w-0">
                <h2 id="hero-title" className="text-sm text-muted-foreground">
                    Hidden in your heart
                </h2>
                <p className="mt-2 flex flex-wrap items-baseline gap-x-2">
                    <span className="text-6xl leading-none font-semibold tracking-tight">
                        {shown.toLocaleString()}
                    </span>
                    <span className="text-lg text-muted-foreground">
                        {words === 1 ? 'word' : 'words'} memorized
                    </span>
                </p>
                <MemoryBar progress={progress} className="mt-5 h-2.5" />
                <p className="mt-2 text-sm text-muted-foreground">
                    {total_units === 0
                        ? 'Add a verse or a text to start.'
                        : `${progressText(progress)}, of ${total_units} in your library`}
                </p>
            </div>

            <dl className="grid grid-cols-3 gap-4 text-sm sm:grid-cols-1 sm:gap-2">
                {(
                    [
                        ['memorized', memorized, 'Memorized'],
                        ['learning', learning, 'Learning'],
                        ['new', fresh, 'New'],
                    ] as const
                ).map(([state, count, label]) => (
                    <div
                        key={state}
                        className="flex items-center gap-2 sm:justify-end"
                    >
                        <Cell state={state} />
                        <dt className="text-muted-foreground">{label}</dt>
                        <dd className="font-semibold">{count}</dd>
                    </div>
                ))}
            </dl>
        </section>
    );
}

// One verse or card. The fill says how well it's known, so the states differ
// in shape as well as color: hollow, half full, full.
function Cell({ state }: { state: CellState }) {
    return (
        <span
            aria-hidden="true"
            className={cn(
                'relative inline-block size-2.5 shrink-0 overflow-hidden rounded-[2px]',
                state === 'memorized' && 'bg-grade-easy',
                state === 'learning' && 'border border-primary/70',
                state === 'new' && 'border border-muted-foreground/40',
            )}
        >
            {state === 'learning' && (
                <span className="absolute inset-x-0 bottom-0 h-1/2 bg-primary/70" />
            )}
        </span>
    );
}

function Streak({
    streak,
    longest,
    days,
}: {
    streak: number;
    longest: number;
    days: CalendarDay[];
}) {
    const lastWeek = days.slice(-7);

    return (
        <section className="rounded-lg border bg-card p-5">
            <h2 className="text-sm text-muted-foreground">Streak</h2>
            <p className="mt-1 flex items-center gap-2">
                <Flame
                    aria-hidden="true"
                    className={cn(
                        'size-8',
                        streak > 0
                            ? 'fill-word-wrong/15 text-word-wrong'
                            : 'text-muted-foreground',
                    )}
                />
                <span className="text-4xl leading-none font-semibold">
                    {streak}
                </span>
                <span className="text-muted-foreground">
                    {streak === 1 ? 'day' : 'days'} running
                </span>
            </p>
            <p className="mt-1 text-sm text-muted-foreground">
                {streak > 1 && streak >= longest
                    ? 'Your longest yet.'
                    : `Longest: ${longest} ${longest === 1 ? 'day' : 'days'}`}
            </p>

            <ol className="mt-5 grid grid-cols-7 gap-1 text-center text-xs text-muted-foreground">
                {lastWeek.map((day, index) => {
                    const practiced = (day.count ?? 0) > 0;
                    const isToday = index === lastWeek.length - 1;

                    return (
                        <li
                            key={day.date}
                            className="flex flex-col items-center gap-1.5"
                        >
                            <span
                                className={cn(
                                    'flex size-8 items-center justify-center rounded-full',
                                    practiced
                                        ? 'bg-primary text-primary-foreground'
                                        : 'border border-dashed border-muted-foreground/50',
                                    isToday &&
                                        'ring-2 ring-ring ring-offset-2 ring-offset-card',
                                )}
                            >
                                {practiced && (
                                    <Check
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                )}
                            </span>
                            <span className={cn(isToday && 'text-foreground')}>
                                {isToday ? 'Today' : weekday(day.date)}
                            </span>
                            <span className="sr-only">
                                {practiced ? 'practiced' : 'no practice'}
                            </span>
                        </li>
                    );
                })}
            </ol>
        </section>
    );
}

function weekday(date: string) {
    return new Date(`${date}T00:00:00`).toLocaleDateString(undefined, {
        weekday: 'short',
    });
}

// Reviews due over the next week, as one bar a day.
function ComingUp({ days }: { days: { date: string; count: number }[] }) {
    const most = Math.max(1, ...days.map((day) => day.count));
    const total = days.reduce((sum, day) => sum + day.count, 0);

    return (
        <section className="flex flex-col rounded-lg border bg-card p-5">
            <h2 className="text-sm text-muted-foreground">Coming up</h2>
            <p className="mt-1">
                <span className="text-4xl leading-none font-semibold">
                    {total}
                </span>{' '}
                <span className="text-muted-foreground">
                    {total === 1 ? 'review' : 'reviews'} this week
                </span>
            </p>

            <ol className="mt-auto grid h-32 grid-cols-7 items-end gap-2 pt-4 text-center text-xs text-muted-foreground">
                {days.map((day, index) => (
                    <li
                        key={day.date}
                        className="flex h-full flex-col justify-end gap-1"
                    >
                        <span className="text-foreground">
                            {day.count > 0 ? day.count : ''}
                        </span>
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <span className="flex h-16 items-end">
                                    <span
                                        className={cn(
                                            'rise block w-full rounded-t-[4px]',
                                            day.count > 0
                                                ? 'bg-primary'
                                                : 'h-px bg-border',
                                        )}
                                        style={
                                            day.count > 0
                                                ? {
                                                      height: `${Math.max((day.count / most) * 100, 6)}%`,
                                                      animationDelay: `${index * 40}ms`,
                                                  }
                                                : undefined
                                        }
                                    />
                                </span>
                            </TooltipTrigger>
                            <TooltipContent>
                                {formatDay(day.date)}: {day.count}{' '}
                                {day.count === 1 ? 'review' : 'reviews'}
                            </TooltipContent>
                        </Tooltip>
                        <span className={cn(index === 0 && 'text-foreground')}>
                            {index === 0 ? 'Today' : weekday(day.date)}
                        </span>
                    </li>
                ))}
            </ol>
        </section>
    );
}

function Milestones({ milestones }: { milestones: Milestone[] }) {
    const earned = milestones.filter(
        (milestone) => milestone.current >= milestone.target,
    );
    const next = milestones.find(
        (milestone) => milestone.current < milestone.target,
    );

    return (
        <section className="space-y-4">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h2 className="font-display text-2xl">Milestones</h2>
                <p className="text-sm text-muted-foreground">
                    {earned.length} of {milestones.length} earned
                </p>
            </div>

            <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                {milestones.map((milestone, index) =>
                    milestone.current >= milestone.target ? (
                        <li
                            key={milestone.key}
                            className="stamp-in rounded-lg border-2 border-grade-easy/70 p-4"
                            style={{
                                rotate: `${[-1.5, 1, -0.5][index % 3]}deg`,
                                animationDelay: `${earned.indexOf(milestone) * 70}ms`,
                            }}
                        >
                            <p className="flex items-center gap-2 text-sm font-bold tracking-[0.12em] text-grade-easy uppercase">
                                <Check aria-hidden="true" className="size-4" />
                                {milestone.title}
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {milestone.detail}
                                <span className="sr-only"> (earned)</span>
                            </p>
                        </li>
                    ) : (
                        <li
                            key={milestone.key}
                            className={cn(
                                'rounded-lg border border-dashed p-4',
                                milestone === next &&
                                    'border-solid border-primary/50 bg-card',
                            )}
                        >
                            <p className="flex items-baseline justify-between gap-2 font-semibold">
                                {milestone.title}
                                {milestone === next && (
                                    <span className="text-xs font-medium text-primary">
                                        Next up
                                    </span>
                                )}
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {milestone.detail}
                            </p>
                            <div
                                aria-hidden="true"
                                className="mt-3 h-1.5 overflow-hidden rounded-sm bg-muted"
                            >
                                <div
                                    className="score-fill h-full bg-primary"
                                    style={{
                                        width: `${(milestone.current / milestone.target) * 100}%`,
                                    }}
                                />
                            </div>
                            <p className="mt-1.5 text-xs text-muted-foreground">
                                {milestone.current.toLocaleString()} of{' '}
                                {milestone.target.toLocaleString()}
                            </p>
                        </li>
                    ),
                )}
            </ul>
        </section>
    );
}

// Every chapter and text, one square per verse or card, in order. What's
// been started comes first; a long list of untouched chapters waits behind a
// button.
function MemoryBox({ groups }: { groups: BoxGroup[] }) {
    const [showAll, setShowAll] = useState(false);
    const started = (group: BoxGroup) =>
        group.cells.some((cell) => cell !== 'new');
    const sorted = [
        ...groups.filter(started),
        ...groups.filter((group) => !started(group)),
    ];
    const shown = showAll ? sorted : sorted.slice(0, BOX_ROWS);

    return (
        <section className="space-y-4">
            <div className="flex flex-wrap items-end justify-between gap-x-6 gap-y-2">
                <div>
                    <h2 className="font-display text-2xl">Your memory box</h2>
                    <p className="text-sm text-muted-foreground">
                        Every verse and card in your library, one square each.
                    </p>
                </div>
                <p
                    aria-hidden="true"
                    className="flex gap-3 text-xs text-muted-foreground"
                >
                    {(['memorized', 'learning', 'new'] as const).map(
                        (state) => (
                            <span
                                key={state}
                                className="flex items-center gap-1.5 capitalize"
                            >
                                <Cell state={state} />
                                {state}
                            </span>
                        ),
                    )}
                </p>
            </div>

            {groups.length === 0 ? (
                <div className="rounded-lg border border-dashed p-6 text-center">
                    <p className="text-muted-foreground">
                        Your box is empty. Add a chapter or a creed to start
                        filling it.
                    </p>
                    <Button asChild variant="outline" className="mt-3">
                        <Link href={add()}>Add to your library</Link>
                    </Button>
                </div>
            ) : (
                <ul className="divide-y rounded-lg border bg-card">
                    {shown.map((group) => {
                        const memorized = group.cells.filter(
                            (cell) => cell === 'memorized',
                        ).length;
                        const learning = group.cells.filter(
                            (cell) => cell === 'learning',
                        ).length;
                        const all = memorized === group.cells.length;

                        return (
                            <li key={group.url}>
                                <Link
                                    href={group.url}
                                    className="grid gap-2 px-4 py-3 hover:bg-accent sm:grid-cols-[14rem_1fr] sm:items-center sm:gap-4"
                                >
                                    <span className="min-w-0">
                                        <span className="flex items-center gap-1.5 font-medium">
                                            <span className="truncate">
                                                {group.label}
                                            </span>
                                            {all && (
                                                <Check
                                                    aria-label="all memorized"
                                                    className="size-4 shrink-0 text-grade-easy"
                                                />
                                            )}
                                        </span>
                                        <span className="block text-xs text-muted-foreground">
                                            {group.detail} · {memorized} of{' '}
                                            {group.cells.length} memorized
                                            {learning > 0 &&
                                                `, ${learning} learning`}
                                        </span>
                                    </span>
                                    <span
                                        aria-hidden="true"
                                        className="flex flex-wrap gap-[3px]"
                                    >
                                        {group.cells.map((cell, index) => (
                                            <Cell key={index} state={cell} />
                                        ))}
                                    </span>
                                </Link>
                            </li>
                        );
                    })}
                </ul>
            )}

            {sorted.length > BOX_ROWS && (
                <Button
                    type="button"
                    variant="ghost"
                    onClick={() => setShowAll(!showAll)}
                    aria-expanded={showAll}
                >
                    <ChevronDown
                        aria-hidden="true"
                        className={cn(
                            'transition-transform',
                            showAll && 'rotate-180',
                        )}
                    />
                    {showAll
                        ? 'Show fewer'
                        : `Show all ${sorted.length} chapters and texts`}
                </Button>
            )}
        </section>
    );
}

// The average score each week, against the score needed to pass.
function Scores({
    weeks,
    threshold,
}: {
    weeks: WeekScore[];
    threshold: number;
}) {
    const scored = weeks.filter(
        (week): week is WeekScore & { average: number } =>
            week.average !== null,
    );
    const latest = scored.at(-1);
    const first = scored[0];
    const change =
        latest && first && latest !== first
            ? Math.round(latest.average - first.average)
            : 0;

    return (
        <section className="flex flex-col rounded-lg border bg-card p-5">
            <h2 className="text-sm text-muted-foreground">Your scores</h2>
            {latest ? (
                <p className="mt-1">
                    <span className="text-4xl leading-none font-semibold">
                        {Math.round(latest.average)}%
                    </span>{' '}
                    <span className="text-muted-foreground">
                        on average
                        {latest === weeks.at(-1) ? ' this week' : ' lately'}
                    </span>
                </p>
            ) : (
                <p className="mt-1 text-muted-foreground">
                    Your weekly average will show here.
                </p>
            )}
            {change !== 0 && first && (
                <p className="text-sm text-muted-foreground">
                    {change > 0 ? 'Up' : 'Down'} {Math.abs(change)}{' '}
                    {Math.abs(change) === 1 ? 'point' : 'points'} since the week
                    of {formatDate(first.week)}
                </p>
            )}

            <div className="pt-5">
                <div
                    role="img"
                    aria-label={`Average score by week for the last ${weeks.length} weeks. ${scored.map((week) => `Week of ${formatDate(week.week)}: ${Math.round(week.average)}%`).join('. ')}.`}
                    className="relative flex h-24 items-end gap-[2px]"
                >
                    {weeks.map((week, index) => (
                        <Tooltip key={week.week}>
                            <TooltipTrigger asChild>
                                <span className="flex h-full flex-1 items-end">
                                    <span
                                        className={cn(
                                            'rise block w-full rounded-t-[4px]',
                                            week.average === null
                                                ? 'h-px bg-border'
                                                : 'bg-primary',
                                        )}
                                        style={
                                            week.average === null
                                                ? undefined
                                                : {
                                                      height: `${Math.max(week.average, 2)}%`,
                                                      animationDelay: `${index * 30}ms`,
                                                  }
                                        }
                                    />
                                </span>
                            </TooltipTrigger>
                            <TooltipContent>
                                Week of {formatDate(week.week)}:{' '}
                                {week.average === null
                                    ? 'no recitations'
                                    : `${Math.round(week.average)}% across ${week.count} ${week.count === 1 ? 'recitation' : 'recitations'}`}
                            </TooltipContent>
                        </Tooltip>
                    ))}
                    <div
                        aria-hidden="true"
                        className="pointer-events-none absolute inset-x-0 border-t border-dashed border-foreground/60"
                        style={{ bottom: `${threshold}%` }}
                    />
                </div>
                <p className="mt-2 flex justify-between gap-2 text-xs text-muted-foreground">
                    <span>{weeks[0] && formatDate(weeks[0].week)}</span>
                    <span>Dashed line: {threshold}% to pass</span>
                    <span>This week</span>
                </p>
            </div>
        </section>
    );
}

// What's getting better, and the words that keep slipping.
function Changes({
    improved,
    trouble,
    threshold,
}: {
    improved: Improved[];
    trouble: Trouble[];
    threshold: number;
}) {
    const score = (value: number) => (
        <span
            className={cn(
                'font-pencil text-lg leading-none',
                value >= threshold ? 'text-grade-easy' : 'text-word-wrong',
            )}
        >
            {value}%
        </span>
    );

    return (
        <section className="space-y-5 rounded-lg border bg-card p-5">
            <div>
                <h2 className="text-sm text-muted-foreground">
                    Getting stronger
                </h2>
                {improved.length === 0 ? (
                    <p className="mt-2 text-sm text-muted-foreground">
                        Recite a verse a few times to see how it improves.
                    </p>
                ) : (
                    <ul className="mt-2 space-y-1">
                        {improved.map((item) => (
                            <li key={item.item_id}>
                                <Link
                                    href={unitHistory(item.item_id)}
                                    className="-mx-2 flex items-center justify-between gap-3 rounded-sm px-2 py-1.5 hover:bg-accent"
                                >
                                    <span className="min-w-0 truncate font-medium">
                                        {item.label}
                                    </span>
                                    <span className="flex shrink-0 items-center gap-1.5">
                                        {score(item.first)}
                                        <ArrowRight
                                            aria-label="to"
                                            className="size-3.5 text-muted-foreground"
                                        />
                                        {score(item.latest)}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </div>

            <div>
                <h2 className="text-sm text-muted-foreground">
                    Words to watch
                </h2>
                {trouble.length === 0 ? (
                    <p className="mt-2 text-sm text-muted-foreground">
                        Nothing keeps slipping. Words you miss or change more
                        than once will show here.
                    </p>
                ) : (
                    <ul className="mt-2 space-y-1">
                        {trouble.map((word) => (
                            <li key={`${word.item_id}-${word.word}`}>
                                <Link
                                    href={unitHistory(word.item_id)}
                                    className="-mx-2 block rounded-sm px-2 py-1.5 hover:bg-accent"
                                >
                                    <span className="flex flex-wrap items-baseline gap-x-2">
                                        <span className="font-scripture text-lg">
                                            {word.word}
                                        </span>
                                        {word.said && (
                                            <span className="text-sm text-muted-foreground">
                                                you said{' '}
                                                <span className="font-pencil text-word-wrong line-through decoration-1">
                                                    {word.said}
                                                </span>
                                            </span>
                                        )}
                                    </span>
                                    <span className="block text-xs text-muted-foreground">
                                        {withTranslation(
                                            word.label,
                                            word.translation,
                                        )}{' '}
                                        · {word.attempts} times
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </section>
    );
}

function Recent({
    attempts,
    threshold,
}: {
    attempts: RecentAttempt[];
    threshold: number;
}) {
    return (
        <section className="space-y-3">
            <h2 className="font-display text-2xl">Recent recitations</h2>
            {attempts.length === 0 ? (
                <p className="rounded-lg border border-dashed p-6 text-center text-muted-foreground">
                    Your recitations will appear here.
                </p>
            ) : (
                <ul className="divide-y rounded-lg border bg-card">
                    {attempts.map((attempt) => (
                        <li key={attempt.id}>
                            <Link
                                href={unitHistory(attempt.item_id)}
                                className="flex items-center justify-between gap-4 px-4 py-2.5 hover:bg-accent"
                            >
                                <span className="min-w-0">
                                    <span className="block truncate font-medium">
                                        {attempt.label}
                                    </span>
                                    <span className="block text-xs text-muted-foreground">
                                        {formatDay(attempt.practiced_on)}
                                    </span>
                                </span>
                                <span className="flex shrink-0 items-center gap-3">
                                    <span
                                        className={cn(
                                            'font-pencil text-xl leading-none',
                                            attempt.accuracy >= threshold
                                                ? 'text-grade-easy'
                                                : 'text-word-wrong',
                                        )}
                                    >
                                        {attempt.accuracy}%
                                    </span>
                                    <GradeBadge grade={attempt.grade} />
                                </span>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

// One hue, light to dark, by how much was practiced that day.
function levelClass(count: number) {
    if (count === 0) {
        return 'border bg-muted';
    }

    if (count === 1) {
        return 'bg-primary/30';
    }

    if (count <= 3) {
        return 'bg-primary/55';
    }

    return count <= 6 ? 'bg-primary/80' : 'bg-primary';
}

// A month is labeled over the first week that starts in it. The first label is
// dropped if the next would run into it.
function monthLabels(days: CalendarDay[]) {
    const labels: (string | null)[] = [];
    let previous = '';

    for (let index = 0; index < days.length; index += 7) {
        const month = new Date(
            `${days[index].date}T00:00:00`,
        ).toLocaleDateString(undefined, { month: 'short' });

        labels.push(month === previous ? null : month);
        previous = month;
    }

    if (labels.slice(1, 3).some(Boolean)) {
        labels[0] = null;
    }

    return labels;
}

function PracticeCalendar({ days }: { days: CalendarDay[] }) {
    const scroller = useRef<HTMLDivElement>(null);
    const active = days.filter((day) => (day.count ?? 0) > 0).length;

    // On a narrow screen, open on the newest weeks rather than the oldest.
    useEffect(() => {
        if (scroller.current) {
            scroller.current.scrollLeft = scroller.current.scrollWidth;
        }
    }, []);

    return (
        <div className="rounded-lg border bg-card p-4">
            <div ref={scroller} className="overflow-x-auto pb-1">
                <div
                    aria-hidden="true"
                    className="mb-1 grid w-max auto-cols-[12px] grid-flow-col gap-[3px] text-xs text-muted-foreground"
                >
                    {monthLabels(days).map((label, index) => (
                        <span key={index} className="whitespace-nowrap">
                            {label}
                        </span>
                    ))}
                </div>
                <div
                    role="img"
                    aria-label={`Practice calendar: ${active} days practiced in the last year.`}
                    className="grid w-max grid-flow-col grid-rows-7 gap-[3px]"
                >
                    {days.map((day) =>
                        day.count === null ? (
                            <span key={day.date} className="size-3" />
                        ) : (
                            <Tooltip key={day.date}>
                                <TooltipTrigger asChild>
                                    <span
                                        className={cn(
                                            'size-3 rounded-sm',
                                            levelClass(day.count),
                                        )}
                                    />
                                </TooltipTrigger>
                                <TooltipContent>
                                    {formatDay(day.date)}:{' '}
                                    {day.count === 0
                                        ? 'no practice'
                                        : `${day.count} ${day.count === 1 ? 'recitation' : 'recitations'}`}
                                </TooltipContent>
                            </Tooltip>
                        ),
                    )}
                </div>
            </div>
            <div className="mt-2 flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                <span>
                    {active} {active === 1 ? 'day' : 'days'} practiced in the
                    last year
                </span>
                <span className="flex items-center gap-1" aria-hidden="true">
                    Less
                    {[0, 1, 2, 4, 7].map((count) => (
                        <span
                            key={count}
                            className={cn(
                                'size-3 rounded-sm',
                                levelClass(count),
                            )}
                        />
                    ))}
                    More
                </span>
            </div>
        </div>
    );
}

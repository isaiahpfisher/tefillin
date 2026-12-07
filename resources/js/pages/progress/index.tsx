import { Head, Link } from '@inertiajs/react';
import { ArrowRight, Check, ChevronDown } from 'lucide-react';
import { useState } from 'react';
import { EsvNotice } from '@/components/esv-notice';
import Heading from '@/components/heading';
import { Said } from '@/components/index-card';
import { MemoryBar, progressText } from '@/components/memory-bar';
import { ProgressMilestones } from '@/components/progress-milestones';
import type { Milestone } from '@/components/progress-milestones';
import { ProgressPractice } from '@/components/progress-practice';
import type { CalendarDay, DueDay } from '@/components/progress-practice';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useCountUp } from '@/hooks/use-count-up';
import { formatDate } from '@/lib/dates';
import { cn, withTranslation } from '@/lib/utils';
import { dashboard } from '@/routes';
import { unit as unitHistory } from '@/routes/history';
import { add } from '@/routes/library';

const BOX_ROWS = 8;

// The data says "learning", FSRS's word. On screen it's "practicing", since
// learning is the Learn mode.
type CellState = 'new' | 'learning' | 'memorized';

const STATE_LABELS: Record<CellState, string> = {
    memorized: 'Memorized',
    learning: 'Practicing',
    new: 'New',
};

type BoxGroup = {
    label: string;
    detail: string;
    url: string;
    cells: CellState[];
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

type Props = {
    memorized: number;
    learning: number;
    new: number;
    total_units: number;
    words: number;
    recitations: number;
    streak: number;
    longest_streak: number;
    threshold: number;
    week: DueDay[];
    calendar: CalendarDay[];
    box: BoxGroup[];
    milestones: Milestone[];
    weekly_scores: WeekScore[];
    improved: Improved[];
    trouble: Trouble[];
};

export default function Progress(props: Props) {
    const { trouble, threshold } = props;
    const started = props.total_units > 0 && props.recitations > 0;

    return (
        <>
            <Head title="Progress" />

            <div className="w-full space-y-10 p-4 sm:p-6">
                <div>
                    <Heading title="Progress" />
                    <Hero {...props} />
                </div>

                {started ? (
                    <>
                        <ProgressPractice
                            streak={props.streak}
                            longest={props.longest_streak}
                            week={props.week}
                            calendar={props.calendar}
                        />

                        <MemoryBox groups={props.box} />

                        <div className="grid gap-4 md:grid-cols-2">
                            <WordsToWatch trouble={trouble} />
                            <Scores
                                weeks={props.weekly_scores}
                                improved={props.improved}
                                threshold={threshold}
                            />
                        </div>

                        <ProgressMilestones milestones={props.milestones} />

                        {trouble.some((word) => word.translation === 'ESV') && (
                            <EsvNotice />
                        )}
                    </>
                ) : (
                    <NothingYet hasLibrary={props.total_units > 0} />
                )}
            </div>
        </>
    );
}

// A new account gets one next step, not a page of zeros.
function NothingYet({ hasLibrary }: { hasLibrary: boolean }) {
    return (
        <div className="rounded-lg border border-dashed p-6 text-center">
            <p className="text-muted-foreground">
                {hasLibrary
                    ? 'Recite a verse or card to start. Your streak, your memory box, and the words to watch will show here.'
                    : 'Add a chapter or a text, then recite it. Your streak, your memory box, and the words to watch will show here.'}
            </p>
            <Button asChild className="mt-4">
                {hasLibrary ? (
                    <Link href={dashboard()}>Go to Today</Link>
                ) : (
                    <Link href={add()}>Add to your library</Link>
                )}
            </Button>
        </div>
    );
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
                        ? 'Nothing in your library yet.'
                        : `${progressText(progress)}, of ${total_units} ${total_units === 1 ? 'verse or card' : 'verses and cards'} in your library`}
                </p>
            </div>

            {total_units > 0 && (
                <dl className="grid grid-cols-3 gap-4 text-sm sm:grid-cols-1 sm:gap-2">
                    {(
                        [
                            ['memorized', memorized],
                            ['learning', learning],
                            ['new', fresh],
                        ] as const
                    ).map(([state, count]) => (
                        <div
                            key={state}
                            className="flex items-center gap-2 sm:justify-end"
                        >
                            <Cell state={state} />
                            <dt className="text-muted-foreground">
                                {STATE_LABELS[state]}
                            </dt>
                            <dd className="font-semibold">{count}</dd>
                        </div>
                    ))}
                </dl>
            )}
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
        <section aria-labelledby="box-title" className="space-y-4">
            <div className="flex flex-wrap items-end justify-between gap-x-6 gap-y-2">
                <div>
                    <h2 id="box-title" className="font-display text-2xl">
                        Your memory box
                    </h2>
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
                                className="flex items-center gap-1.5"
                            >
                                <Cell state={state} />
                                {STATE_LABELS[state]}
                            </span>
                        ),
                    )}
                </p>
            </div>

            <ul className="divide-y rounded-lg border bg-card">
                {shown.map((group) => {
                    const memorized = group.cells.filter(
                        (cell) => cell === 'memorized',
                    ).length;
                    const practicing = group.cells.filter(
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
                                        {practicing > 0 &&
                                            `, ${practicing} practicing`}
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

// The words that keep slipping, across every verse and card.
function WordsToWatch({ trouble }: { trouble: Trouble[] }) {
    return (
        <section
            aria-labelledby="trouble-title"
            className="rounded-lg border bg-card p-5"
        >
            <h2 id="trouble-title" className="text-sm text-muted-foreground">
                Words to watch
            </h2>
            {trouble.length === 0 ? (
                <p className="mt-2 text-sm text-muted-foreground">
                    Nothing keeps slipping. Words you miss or change more than
                    once will show here.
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
                                            <Said className="text-base">
                                                {word.said}
                                            </Said>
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
        </section>
    );
}

// The average score each week, against the score needed to pass, and the
// verses and cards that have come furthest.
function Scores({
    weeks,
    improved,
    threshold,
}: {
    weeks: WeekScore[];
    improved: Improved[];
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
        <section
            aria-labelledby="scores-title"
            className="flex flex-col rounded-lg border bg-card p-5"
        >
            <h2 id="scores-title" className="text-sm text-muted-foreground">
                Your scores
            </h2>
            {latest ? (
                <p className="mt-1">
                    <span className="text-3xl leading-none font-semibold">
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

            <div className="pt-4">
                <div
                    role="img"
                    aria-label={`Average score by week for the last ${weeks.length} weeks. ${scored.map((week) => `Week of ${formatDate(week.week)}: ${Math.round(week.average)}%`).join('. ')}.`}
                    className="relative flex h-20 items-end gap-[2px]"
                >
                    {weeks.map((week, index) => (
                        <Tooltip key={week.week}>
                            <TooltipTrigger asChild>
                                <span className="flex h-full flex-1 items-end">
                                    <span
                                        className={cn(
                                            'rise block w-full rounded-t-[3px]',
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

            {improved.length > 0 && (
                <div className="mt-5 border-t pt-4">
                    <h3 className="text-sm text-muted-foreground">
                        Getting stronger
                    </h3>
                    <ul className="mt-1 space-y-0.5">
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
                </div>
            )}
        </section>
    );
}

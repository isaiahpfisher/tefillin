import { Head, Link } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { GradeBadge } from '@/components/grade-badge';
import type { Grade } from '@/components/grade-badge';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { formatDay } from '@/lib/dates';
import { cn } from '@/lib/utils';
import {
    passage as passageHistory,
    unit as unitHistory,
} from '@/routes/history';
import { index } from '@/routes/progress';

type CalendarDay = { date: string; count: number | null };

type RecentAttempt = {
    id: number;
    kind: 'unit' | 'passage';
    item_id: number;
    label: string;
    practiced_on: string;
    accuracy: number;
    grade: Grade;
};

export default function Progress({
    memorized,
    total_units,
    streak,
    week,
    calendar,
    recent,
}: {
    memorized: number;
    total_units: number;
    streak: number;
    week: { date: string; count: number }[];
    calendar: CalendarDay[];
    recent: RecentAttempt[];
}) {
    return (
        <>
            <Head title="Progress" />

            <div className="w-full space-y-10 p-4 sm:p-6">
                <h1 className="font-display text-4xl">Progress</h1>

                <dl className="grid gap-3 sm:grid-cols-3">
                    <Stat
                        label="Memorized"
                        value={String(memorized)}
                        detail={`of ${total_units} ${total_units === 1 ? 'item' : 'items'}, reviewed 3+ weeks apart`}
                    />
                    <Stat
                        label="Daily streak"
                        value={String(streak)}
                        detail={streak === 1 ? 'day' : 'days'}
                    />
                    <Stat
                        label="Due today"
                        value={String(week[0]?.count ?? 0)}
                        detail={week[0]?.count === 1 ? 'review' : 'reviews'}
                    />
                </dl>

                <section>
                    <h2 className="mb-3 font-semibold">Practice</h2>
                    <PracticeCalendar days={calendar} />
                </section>

                <section>
                    <h2 className="mb-3 font-semibold">Reviews this week</h2>
                    <DueWeek days={week} />
                </section>

                <section>
                    <h2 className="mb-2 font-semibold">Recent recitations</h2>
                    {recent.length === 0 ? (
                        <p className="rounded-lg border border-dashed p-6 text-center text-muted-foreground">
                            Your recitations will appear here.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border bg-card">
                            {recent.map((attempt) => (
                                <li key={attempt.id}>
                                    <Link
                                        href={
                                            attempt.kind === 'passage'
                                                ? passageHistory(
                                                      attempt.item_id,
                                                  )
                                                : unitHistory(attempt.item_id)
                                        }
                                        className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-3 hover:bg-accent"
                                    >
                                        <span className="min-w-0">
                                            <span className="block font-medium">
                                                {attempt.label}
                                            </span>
                                            <span className="block text-sm text-muted-foreground">
                                                {formatDay(
                                                    attempt.practiced_on,
                                                )}
                                            </span>
                                        </span>
                                        <span className="flex items-center gap-3 text-sm text-muted-foreground tabular-nums">
                                            {attempt.accuracy}%
                                            <GradeBadge grade={attempt.grade} />
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}

function Stat({
    label,
    value,
    detail,
}: {
    label: string;
    value: string;
    detail: string;
}) {
    return (
        <div className="rounded-lg border bg-card p-4">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="mt-1 font-display text-4xl tabular-nums">{value}</dd>
            <dd className="text-sm text-muted-foreground">{detail}</dd>
        </div>
    );
}

// One hue, light to dark, by how much was practiced that day.
function levelClass(count: number) {
    if (count === 0) {
        return 'bg-muted';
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
                                            'size-3 rounded-[2px]',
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
                                'size-3 rounded-[2px]',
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

function DueWeek({ days }: { days: { date: string; count: number }[] }) {
    const most = Math.max(1, ...days.map((day) => day.count));

    return (
        <ul className="space-y-1.5 rounded-lg border bg-card p-4">
            {days.map((day, index) => (
                <li
                    key={day.date}
                    className="grid grid-cols-[6.5rem_1fr_2rem] items-center gap-3 text-sm"
                >
                    <span className="text-muted-foreground">
                        {index === 0 ? 'Today' : formatDay(day.date)}
                    </span>
                    <span className="h-2.5">
                        {day.count > 0 && (
                            <span
                                className="block h-full rounded-r-[4px] bg-primary"
                                style={{
                                    width: `${(day.count / most) * 100}%`,
                                }}
                            />
                        )}
                    </span>
                    <span className="text-right tabular-nums">{day.count}</span>
                </li>
            ))}
        </ul>
    );
}

Progress.layout = {
    breadcrumbs: [{ title: 'Progress', href: index() }],
};

import { Flame } from 'lucide-react';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { formatDay } from '@/lib/dates';
import { cn } from '@/lib/utils';

export type CalendarDay = { date: string; count: number | null };

export type DueDay = { date: string; count: number };

/** "You’ve practiced today. That’s 4 days running." */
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

/**
 * The streak, the reviews coming up this week, and the last twelve weeks of
 * practice, side by side in one strip.
 */
export function ProgressPractice({
    streak,
    longest,
    week,
    calendar,
}: {
    streak: number;
    longest: number;
    week: DueDay[];
    calendar: CalendarDay[];
}) {
    const practicedToday =
        (calendar.findLast((day) => day.count !== null)?.count ?? 0) > 0;

    return (
        <section
            aria-label="Practice"
            className="grid divide-y rounded-lg border bg-card md:grid-cols-[minmax(0,0.8fr)_minmax(0,1fr)_auto] md:divide-x md:divide-y-0"
        >
            <Streak
                streak={streak}
                longest={longest}
                practicedToday={practicedToday}
            />
            <ComingUp days={week} />
            <Weeks days={calendar} />
        </section>
    );
}

function Streak({
    streak,
    longest,
    practicedToday,
}: {
    streak: number;
    longest: number;
    practicedToday: boolean;
}) {
    return (
        <div className="p-4">
            <h3 className="text-sm text-muted-foreground">Streak</h3>
            <p className="mt-1 flex items-center gap-2">
                <Flame
                    aria-hidden="true"
                    className={cn(
                        'size-7',
                        streak > 0
                            ? 'fill-word-wrong/15 text-word-wrong'
                            : 'text-muted-foreground',
                    )}
                />
                <span className="text-3xl leading-none font-semibold">
                    {streak}
                </span>
                <span className="text-muted-foreground">
                    {streak === 1 ? 'day' : 'days'} running
                </span>
            </p>
            <p className="mt-2 text-sm">
                {streakMessage(streak, practicedToday)}
            </p>
            <p className="mt-1 text-sm text-muted-foreground">
                {streak > 1 && streak >= longest
                    ? 'Your longest yet.'
                    : `Longest: ${longest} ${longest === 1 ? 'day' : 'days'}`}
            </p>
        </div>
    );
}

function weekday(date: string) {
    return new Date(`${date}T00:00:00`).toLocaleDateString(undefined, {
        weekday: 'short',
    });
}

// Reviews due over the next week, one bar a day. Anything overdue is today's.
function ComingUp({ days }: { days: DueDay[] }) {
    const most = Math.max(1, ...days.map((day) => day.count));
    const total = days.reduce((sum, day) => sum + day.count, 0);

    return (
        <div className="p-4">
            <h3 className="text-sm text-muted-foreground">Coming up</h3>
            <p className="mt-1">
                <span className="text-3xl leading-none font-semibold">
                    {total}
                </span>{' '}
                <span className="text-muted-foreground">
                    {total === 1 ? 'review' : 'reviews'} this week
                </span>
            </p>

            <ol className="mt-3 grid grid-cols-7 gap-1.5 text-center text-xs text-muted-foreground">
                {days.map((day, index) => (
                    <li key={day.date} className="flex flex-col gap-1">
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <span className="flex h-10 items-end">
                                    <span
                                        className={cn(
                                            'rise block w-full rounded-t-[3px]',
                                            day.count > 0
                                                ? 'bg-primary'
                                                : 'h-px bg-border',
                                        )}
                                        style={
                                            day.count > 0
                                                ? {
                                                      height: `${Math.max((day.count / most) * 100, 8)}%`,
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
                        <span className="sr-only">
                            {day.count} {day.count === 1 ? 'review' : 'reviews'}
                        </span>
                    </li>
                ))}
            </ol>
        </div>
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

// The last twelve weeks, a column a week from Sunday, a square a day.
function Weeks({ days }: { days: CalendarDay[] }) {
    const active = days.filter((day) => (day.count ?? 0) > 0).length;
    const weeks = days.length / 7;

    return (
        <div className="p-4">
            <h3 className="text-sm text-muted-foreground">
                Last {weeks} weeks
            </h3>
            <div
                role="img"
                aria-label={`${active} days practiced in the last ${weeks} weeks.`}
                className="mt-2 grid w-max grid-flow-col grid-rows-7 gap-[3px]"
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
            <p className="mt-2 flex items-center justify-between gap-3 text-xs text-muted-foreground">
                <span>
                    {active} {active === 1 ? 'day' : 'days'} practiced
                </span>
                <span className="flex items-center gap-1" aria-hidden="true">
                    Less
                    {[0, 1, 4, 7].map((count) => (
                        <span
                            key={count}
                            className={cn(
                                'size-2.5 rounded-sm',
                                levelClass(count),
                            )}
                        />
                    ))}
                    More
                </span>
            </p>
        </div>
    );
}

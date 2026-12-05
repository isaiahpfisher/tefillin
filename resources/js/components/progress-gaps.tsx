import type { Grade } from '@/components/grade-badge';
import { formatDate, formatDay } from '@/lib/dates';
import { cn } from '@/lib/utils';

/** The days between two counted recitations, and how the second one went. */
export type Gap = { days: number; grade: Grade; practiced_on: string };

/** Older gaps are dropped past this many, keeping their numbering. */
const SHOWN = 12;

function ordinal(n: number) {
    const tens = n % 100;
    const suffix =
        tens >= 11 && tens <= 13
            ? 'th'
            : ({ 1: 'st', 2: 'nd', 3: 'rd' }[n % 10] ?? 'th');

    return `${n}${suffix}`;
}

function days(n: number) {
    return n === 1 ? '1 day' : `${n} days`;
}

// What the recitation that ended a gap says about it. A slip or a miss
// means the gap ran long, so it's marked in words as well as color.
const ENDED: Partial<Record<Grade, string>> = {
    hard: 'then a slip',
    again: 'then missed',
};

/**
 * The days between reviews, one bar each, ending with a dashed bar for the
 * next one. Growing bars are spaced repetition working.
 */
export function ProgressGaps({
    gaps,
    nextDueIn,
    nextDueOn,
}: {
    gaps: Gap[];
    nextDueIn: number;
    nextDueOn: string;
}) {
    const first = Math.max(0, gaps.length - SHOWN);
    const shown = gaps.slice(first);
    const longest = Math.max(1, nextDueIn, ...shown.map((gap) => gap.days));
    const width = (n: number) => `${Math.max((n / longest) * 100, 2)}%`;

    return (
        <div className="rounded-lg border bg-card p-4">
            <ol className="grid grid-cols-[2.75rem_minmax(0,1fr)_auto] gap-x-3 gap-y-1.5 text-sm">
                {shown.map((gap, index) => {
                    const ended = ENDED[gap.grade];

                    return (
                        <li
                            key={`${gap.practiced_on}-${index}`}
                            title={`Recited ${formatDay(gap.practiced_on)}`}
                            className="col-span-3 grid grid-cols-subgrid items-center"
                        >
                            <span className="text-muted-foreground">
                                {ordinal(first + index + 1)}
                            </span>
                            <span
                                aria-hidden="true"
                                className={cn(
                                    'block h-2.5 rounded-sm',
                                    ended ? 'bg-grade-hard' : 'bg-grade-easy',
                                )}
                                style={{ width: width(gap.days) }}
                            />
                            <span className="tabular-nums">
                                {days(gap.days)}
                                {ended && (
                                    <span className="text-grade-hard">
                                        {' '}
                                        · {ended}
                                    </span>
                                )}
                            </span>
                        </li>
                    );
                })}
                <li
                    title={formatDate(nextDueOn)}
                    className="col-span-3 grid grid-cols-subgrid items-center"
                >
                    <span className="text-muted-foreground">Next</span>
                    <span
                        aria-hidden="true"
                        className="block h-2.5 rounded-sm border border-dashed border-grade-easy"
                        style={{ width: width(nextDueIn) }}
                    />
                    <span className="tabular-nums">
                        {nextDueIn === 0 ? 'Today' : days(nextDueIn)}
                    </span>
                </li>
            </ol>
            <p className="mt-3 text-xs text-muted-foreground">
                Each perfect recitation roughly doubles the gap. A slip shortens
                the next one.
            </p>
        </div>
    );
}

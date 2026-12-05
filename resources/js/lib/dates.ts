// Dates are calendar days, so parse them as local to avoid shifting by a day.
// The year is shown only when it isn't this one.
function format(date: string, options: Intl.DateTimeFormatOptions): string {
    const day = new Date(`${date}T00:00:00`);

    return day.toLocaleDateString(undefined, {
        ...options,
        month: 'short',
        day: 'numeric',
        ...(day.getFullYear() === new Date().getFullYear()
            ? {}
            : { year: 'numeric' }),
    });
}

/** "Nov 29", or "Jul 2, 2027" in another year. */
export function formatDate(date: string): string {
    return format(date, {});
}

/** "Sun, Nov 29", or "Fri, Jul 2, 2027" in another year. */
export function formatDay(date: string): string {
    return format(date, { weekday: 'short' });
}

const DAY_MS = 24 * 60 * 60 * 1000;

/**
 * Today's date as the schedule counts days: practice days roll over at
 * 4:00 AM, so 1 AM still belongs to yesterday.
 */
export function practiceToday(now: Date = new Date()): string {
    const day = new Date(now.getTime() - 4 * 60 * 60 * 1000);

    return [
        day.getFullYear(),
        String(day.getMonth() + 1).padStart(2, '0'),
        String(day.getDate()).padStart(2, '0'),
    ].join('-');
}

/** Whole days from one calendar date to another. */
export function daysBetween(from: string, to: string): number {
    return Math.round(
        (Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) /
            DAY_MS,
    );
}

/** "1 day", "19 days", "3 weeks", "about 2 months". */
export function spanOfDays(days: number): string {
    if (days < 14) {
        return days === 1 ? '1 day' : `${days} days`;
    }

    if (days < 60) {
        return `${Math.round(days / 7)} weeks`;
    }

    const months = Math.round(days / 30);

    return months === 1 ? 'about a month' : `about ${months} months`;
}

/**
 * When something comes back, in the same words everywhere (§7.1): "Today"
 * for anything due or overdue, then "Tomorrow", "In 5 days", "In 3 weeks".
 */
export function whenDue(date: string, today: string = practiceToday()): string {
    const days = daysBetween(today, date);

    if (days <= 0) {
        return 'Today';
    }

    return days === 1 ? 'Tomorrow' : `In ${spanOfDays(days)}`;
}

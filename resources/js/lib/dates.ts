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

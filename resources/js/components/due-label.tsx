import { cn } from '@/lib/utils';

export function DueLabel({
    dueOn,
    isDue,
}: {
    dueOn: string | null;
    isDue: boolean;
}) {
    return (
        <span
            className={cn(
                'text-sm whitespace-nowrap',
                isDue
                    ? 'font-medium text-grade-again'
                    : 'text-muted-foreground',
            )}
        >
            {dueOn === null
                ? 'New'
                : isDue
                  ? 'Due now'
                  : `Due ${format(dueOn)}`}
        </span>
    );
}

// Dates are calendar days, so parse them as local to avoid shifting by a day.
function format(date: string) {
    return new Date(`${date}T00:00:00`).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
    });
}

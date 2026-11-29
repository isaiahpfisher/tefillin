import { formatDate } from '@/lib/dates';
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
                  : `Due ${formatDate(dueOn)}`}
        </span>
    );
}

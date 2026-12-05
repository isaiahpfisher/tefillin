import { formatDate, whenDue } from '@/lib/dates';
import { cn } from '@/lib/utils';

/**
 * When a verse or card comes back, in the same relative words everywhere.
 * Due is a task, not a warning, so it's ballpoint blue, never red pencil.
 */
export function DueLabel({
    dueOn,
    isDue,
    className,
}: {
    dueOn: string | null;
    isDue: boolean;
    className?: string;
}) {
    if (dueOn === null) {
        return (
            <span
                className={cn(
                    'rounded-sm border border-dashed px-1.5 py-0.5 text-xs whitespace-nowrap text-muted-foreground',
                    className,
                )}
            >
                New
            </span>
        );
    }

    return (
        <span
            title={formatDate(dueOn)}
            className={cn(
                'rounded-sm border px-1.5 py-0.5 text-xs whitespace-nowrap',
                isDue
                    ? 'border-primary font-semibold text-primary'
                    : 'text-muted-foreground',
                className,
            )}
        >
            {isDue ? 'Due today' : whenDue(dueOn)}
        </span>
    );
}

import { cn } from '@/lib/utils';

export type Grade = 'again' | 'hard' | 'good' | 'easy';

const colors: Record<Grade, string> = {
    again: 'text-grade-again',
    hard: 'text-grade-hard',
    good: 'text-grade-good',
    easy: 'text-grade-easy',
};

export function GradeBadge({
    grade,
    className,
}: {
    grade: Grade;
    className?: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-sm border border-current px-2 py-1 text-xs leading-none font-semibold capitalize',
                colors[grade],
                className,
            )}
        >
            <span className="size-1.5 rounded-full bg-current" />
            {grade}
        </span>
    );
}

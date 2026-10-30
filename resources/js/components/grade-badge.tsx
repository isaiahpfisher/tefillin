import { cn } from '@/lib/utils';

export type Grade = 'Again' | 'Hard' | 'Good' | 'Easy';

const colors: Record<Grade, string> = {
    Again: 'text-grade-again',
    Hard: 'text-grade-hard',
    Good: 'text-grade-good',
    Easy: 'text-grade-easy',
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
                'inline-flex items-center gap-1.5 rounded-sm border border-current px-2 py-1 text-xs leading-none font-semibold',
                colors[grade],
                className,
            )}
        >
            <span className="size-1.5 rounded-full bg-current" />
            {grade}
        </span>
    );
}

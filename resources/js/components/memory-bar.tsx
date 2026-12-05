import { cn } from '@/lib/utils';

export type Progress = {
    items: number;
    new: number;
    learning: number;
    memorized: number;
    due: number;
};

// How much of a chapter or text is memorized, practicing, and new, as one bar.
// Practicing is hatched as well as tinted, and the counts are always written
// out too, so it never relies on color alone. (The data calls practicing
// "learning", FSRS's word; on screen, learning is the Learn mode.)
export function MemoryBar({
    progress,
    className,
}: {
    progress: Progress;
    className?: string;
}) {
    const { items, learning, memorized } = progress;
    const percent = (count: number) => `${(count / Math.max(items, 1)) * 100}%`;

    return (
        <div
            aria-hidden="true"
            className={cn(
                'flex h-1.5 overflow-hidden rounded-sm bg-muted',
                className,
            )}
        >
            <div
                className="h-full bg-grade-easy"
                style={{ width: percent(memorized) }}
            />
            <div
                className="hatched h-full bg-primary/45"
                style={{ width: percent(learning) }}
            />
        </div>
    );
}

/** "4 memorized · 2 practicing · 1 new" */
export function progressText({ new: fresh, learning, memorized }: Progress) {
    return [
        memorized > 0 && `${memorized} memorized`,
        learning > 0 && `${learning} practicing`,
        fresh > 0 && `${fresh} new`,
    ]
        .filter(Boolean)
        .join(' · ');
}

export function DueBadge({ due }: { due: number }) {
    if (due === 0) {
        return null;
    }

    return (
        <span className="inline-flex items-center gap-1 rounded-sm border border-primary px-1.5 py-0.5 text-xs font-semibold whitespace-nowrap text-primary">
            {due} to review
        </span>
    );
}

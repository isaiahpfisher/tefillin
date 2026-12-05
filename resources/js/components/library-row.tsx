import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { DueBadge, MemoryBar, progressText } from '@/components/memory-bar';
import type { Progress } from '@/components/memory-bar';

export type LibraryItem = Progress & {
    key: string;
    href: string;
    title: string;
    /** The translation's code, for a chapter of the Bible. */
    code?: string;
    /** The translation's full name, read out in place of the code. */
    translation?: string;
    /** "All 6 verses", "107 cards in 11 sections" */
    size: string;
};

/**
 * One chapter or text in the library: its name, how much of it is memorized,
 * and how many are waiting to be reviewed. The whole row opens it.
 */
export function LibraryRow({ item }: { item: LibraryItem }) {
    const progress = progressText(item);
    const details = [item.size, progress].filter(Boolean).join(' · ');
    const label = [
        item.translation ? `${item.title}, ${item.translation}` : item.title,
        details,
        item.due > 0 && `${item.due} to review`,
    ]
        .filter(Boolean)
        .join('. ');

    return (
        <Link
            href={item.href}
            aria-label={label}
            className="group flex items-center gap-4 px-4 py-3 outline-none hover:bg-accent focus-visible:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset"
        >
            <div className="min-w-0 flex-1 space-y-1.5">
                <div className="flex items-start justify-between gap-3">
                    <p className="flex flex-wrap items-baseline gap-x-2">
                        <span className="font-semibold">{item.title}</span>
                        {item.code && (
                            <span className="font-reference text-xs text-muted-foreground">
                                {item.code}
                            </span>
                        )}
                    </p>
                    <DueBadge due={item.due} />
                </div>
                <MemoryBar progress={item} />
                <p className="text-sm text-muted-foreground">{details}</p>
            </div>
            <ChevronRight className="size-5 shrink-0 text-muted-foreground group-hover:text-foreground" />
        </Link>
    );
}

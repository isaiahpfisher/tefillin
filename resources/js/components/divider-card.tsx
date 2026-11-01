import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

// A card-file divider: a card with a typed tab on its top edge. The tab sits
// above the card, so leave 1.75rem of space over it.
export function DividerCard({
    tab,
    className,
    children,
}: {
    tab: string;
    className?: string;
    children: ReactNode;
}) {
    return (
        <div
            className={cn(
                'relative rounded-lg rounded-tl-none border bg-card p-4 shadow-sm',
                className,
            )}
        >
            <span className="absolute -top-7 -left-px h-7 rounded-t-lg border border-b-0 bg-card px-3 pt-1 font-reference text-sm">
                {tab}
            </span>
            {children}
        </div>
    );
}

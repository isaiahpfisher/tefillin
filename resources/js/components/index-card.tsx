import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

// A memory card: the reference typed on a red header rule, an optional score
// in red pencil, and the text on ruled lines.
export function IndexCard({
    reference,
    score,
    footer,
    className,
    children,
}: {
    reference: string;
    score?: string;
    footer?: ReactNode;
    className?: string;
    children: ReactNode;
}) {
    return (
        <article
            className={cn(
                'rounded-lg border bg-card px-4 pt-4 pb-4 shadow-lg sm:px-7',
                className,
            )}
        >
            <div className="flex items-baseline justify-between gap-3 border-b-2 border-word-wrong pb-2 font-reference">
                <span>{reference}</span>
                {score && (
                    <span className="-rotate-4 font-pencil text-3xl leading-none text-word-wrong">
                        {score}
                    </span>
                )}
            </div>
            <div className="ruled-lines mt-6 font-scripture text-xl/[2.7rem] sm:text-2xl/[2.7rem]">
                {children}
            </div>
            {footer && (
                <div className="mt-3.5 flex flex-wrap items-center gap-x-3 gap-y-2 font-reference text-sm text-muted-foreground">
                    {footer}
                </div>
            )}
        </article>
    );
}

// A target word struck through, with what was said written above it.
export function WordSwapped({
    said,
    children,
}: {
    said: string;
    children: ReactNode;
}) {
    return (
        <span className="word-swapped" data-said={said}>
            {children}
        </span>
    );
}

// A target word circled because it was never said.
export function WordMissed({ children }: { children: ReactNode }) {
    return <span className="word-missed">{children}</span>;
}

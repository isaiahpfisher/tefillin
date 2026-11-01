import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

// A memory card: the reference typed on a red header rule, an optional score
// in red pencil, and the text on ruled lines.
export function IndexCard({
    reference,
    score,
    perfect = false,
    footer,
    className,
    children,
}: {
    reference: string;
    score?: string;
    perfect?: boolean;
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
                    <span
                        className={cn(
                            '-rotate-4 font-pencil text-3xl leading-none',
                            perfect ? 'text-grade-easy' : 'text-word-wrong',
                        )}
                    >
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

// Where a word was skipped during a recitation, without saying which word.
export function WordGap() {
    return (
        <span
            aria-label="skipped"
            className="mx-0.5 inline-block h-0.5 w-[1.5em] bg-word-skipped align-baseline"
        />
    );
}

// A target word circled because it was never said.
export function WordMissed({ children }: { children: ReactNode }) {
    return <span className="word-missed">{children}</span>;
}

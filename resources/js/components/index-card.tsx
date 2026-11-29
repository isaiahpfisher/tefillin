import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

// A memory card: the reference typed on a red header rule, an optional score
// in red pencil, and the text on ruled lines.
export function IndexCard({
    reference,
    prompt,
    score,
    passed = false,
    marked = false,
    footer,
    className,
    children,
}: {
    reference: string;
    /** A question or title to answer, above the ruled lines. */
    prompt?: ReactNode;
    score?: string;
    /** Whether the score passes, so it's written in green. */
    passed?: boolean;
    /** Whether the text has notes above it. */
    marked?: boolean;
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
                            passed ? 'text-grade-easy' : 'text-word-wrong',
                        )}
                    >
                        {score}
                    </span>
                )}
            </div>
            {prompt && (
                <div className="mt-5 font-scripture text-xl font-medium text-balance sm:text-2xl">
                    {prompt}
                </div>
            )}
            <div
                className={cn(
                    'ruled-lines mt-6 font-scripture',
                    marked
                        ? 'ruled-lines-marked text-xl/[3.25rem] sm:text-2xl/[3.25rem]'
                        : 'text-xl/[2.7rem] sm:text-2xl/[2.7rem]',
                )}
            >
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

// The text as written, with what was said crossed out above it.
export function WordChanged({
    said,
    children,
}: {
    said: string;
    children: ReactNode;
}) {
    return (
        <span className="word-noted">
            <span className="word-changed">{children}</span>
            <span className="word-said">
                <span className="sr-only">(you said </span>
                <del>{said}</del>
                <span className="sr-only">)</span>
            </span>
        </span>
    );
}

// The text as written, with what was said above it. It isn't crossed out, as
// it wasn't counted as a mistake.
export function WordAllowed({
    said,
    reworded,
    children,
}: {
    said: string | null;
    reworded: boolean;
    children: ReactNode;
}) {
    const text = (
        <span className={reworded ? 'word-reworded' : 'word-forgiven'}>
            {children}
        </span>
    );

    if (!said) {
        return text;
    }

    return (
        <span className="word-noted">
            {text}
            <span className="word-said word-said-quiet">
                <span className="sr-only">(you said </span>
                {said}
                <span className="sr-only">)</span>
            </span>
        </span>
    );
}

// Where something was added, as a proofreader would mark it.
export function Caret({ className }: { className?: string }) {
    return (
        <span
            aria-hidden="true"
            className={cn('font-sans font-semibold', className)}
        >
            ∧
        </span>
    );
}

// Something said that isn't in the text, crossed out above a caret.
export function WordAdded({
    children,
    counts = true,
}: {
    children: ReactNode;
    counts?: boolean;
}) {
    return (
        <span className="word-noted">
            <Caret
                className={counts ? 'text-word-wrong' : 'text-muted-foreground'}
            />
            <span className={cn('word-said', !counts && 'word-said-quiet')}>
                <span className="sr-only">
                    {counts ? '(added: ' : '(added, not counted: '}
                </span>
                {counts ? <del>{children}</del> : children}
                <span className="sr-only">)</span>
            </span>
        </span>
    );
}

// Text that was never said. Words missed in a row share one mark.
export function WordMissed({ children }: { children: ReactNode }) {
    return (
        <span className="word-missed">
            <span className="sr-only">(missed: </span>
            {children}
            <span className="sr-only">)</span>
        </span>
    );
}

// Where something was skipped during a recitation, without saying what.
export function WordGap() {
    return (
        <span
            role="img"
            aria-label="skipped"
            className="mx-0.5 inline-block w-[2em] border-b-3 border-dashed border-word-skipped align-baseline"
        />
    );
}

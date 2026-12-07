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
                <div className="mt-5 font-scripture text-xl font-medium text-pretty sm:text-2xl">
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
                <div className="mt-3.5 flex flex-wrap items-center gap-x-3 gap-y-2 text-sm text-muted-foreground">
                    {footer}
                </div>
            )}
        </article>
    );
}

// What was said, in the reader's ink, marked up in red pencil where it
// differs from the text. Short corrections are written above the line; long
// ones follow inline, so they can wrap.

// A word said in place of the text's: struck through, with the right word
// written above it.
export function WordChanged({
    said,
    inline = false,
    children,
}: {
    said: string;
    /** Write the correction after it, for long stretches. */
    inline?: boolean;
    children: ReactNode;
}) {
    const struck = (
        <del className="said">
            <span className="sr-only">(you said </span>
            {said}
            <span className="sr-only">)</span>
        </del>
    );
    const correction = (
        <span className={inline ? 'correction' : 'correction-above'}>
            <span className="sr-only">(should be </span>
            {children}
            <span className="sr-only">)</span>
        </span>
    );

    return inline ? (
        <>
            {struck} {correction}
        </>
    ) : (
        <span className="word-noted">
            {struck}
            {correction}
        </span>
    );
}

// Words left out: a caret where they belong, with them written above it.
export function WordMissed({
    inline = false,
    children,
}: {
    /** Write them after the caret, for long stretches. */
    inline?: boolean;
    children: ReactNode;
}) {
    const correction = (
        <span className={inline ? 'correction' : 'correction-above'}>
            <span className="sr-only">(missed: </span>
            {children}
            <span className="sr-only">)</span>
        </span>
    );

    return inline ? (
        <span>
            <Caret className="text-word-wrong" /> {correction}
        </span>
    ) : (
        <span className="word-noted">
            <Caret className="text-word-wrong" />
            {correction}
        </span>
    );
}

// Something said that isn't in the text: struck through. If it wasn't
// counted, such as a filler, it's only muted.
export function WordAdded({
    children,
    counts = true,
}: {
    children: ReactNode;
    counts?: boolean;
}) {
    return counts ? (
        <del className="said">
            <span className="sr-only">(added: </span>
            {children}
            <span className="sr-only">)</span>
        </del>
    ) : (
        <span className="word-forgiven">
            <span className="sr-only">(added, not counted: </span>
            {children}
            <span className="sr-only">)</span>
        </span>
    );
}

// A difference that didn't count, such as modern English: what was said,
// with the text's words above it in plain pencil, not crossed out.
export function WordAllowed({
    said,
    reworded,
    children,
}: {
    said: string | null;
    reworded: boolean;
    children: ReactNode;
}) {
    const style = reworded ? 'word-reworded' : 'word-forgiven';

    if (!said) {
        return <span className={style}>{children}</span>;
    }

    return (
        <span className="word-noted">
            <span className={style}>{said}</span>
            <span className="correction-above correction-quiet">
                <span className="sr-only">(the text says </span>
                {children}
                <span className="sr-only">)</span>
            </span>
        </span>
    );
}

// What the user said, in their own ink. When it cost points, the grader's red
// pencil strikes through it.
export function Said({
    counts = true,
    className,
    children,
}: {
    counts?: boolean;
    className?: string;
    children: ReactNode;
}) {
    const classes = cn('font-scripture text-foreground', className);

    return counts ? (
        <del className={cn('said', classes)}>{children}</del>
    ) : (
        <span className={classes}>{children}</span>
    );
}

// Where something belongs, as a proofreader would mark it.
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

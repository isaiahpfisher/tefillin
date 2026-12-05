import { Link } from '@inertiajs/react';
import { X } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * The slim bar on the focus screens: a way out on the left, where you are in
 * the middle, and how it's graded on the right. There's no navigation, so a
 * stray click can't end a recitation.
 */
export function FocusBar({
    back,
    progress,
    detail,
}: {
    back: { label: string; url: string };
    progress?: ReactNode;
    detail?: ReactNode;
}) {
    return (
        <div className="sticky top-0 z-10 grid grid-cols-[1fr_auto_1fr] items-center gap-3 border-b bg-background px-4 py-2.5 sm:px-6">
            <Link
                href={back.url}
                aria-label={`Close and go back to ${back.label}`}
                className="inline-flex items-center gap-1.5 justify-self-start rounded-sm px-1.5 py-1 text-sm text-muted-foreground hover:bg-accent hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            >
                <X className="size-4" aria-hidden="true" />
                Close
            </Link>
            <div className="justify-self-center">{progress}</div>
            <div className="justify-self-end text-right text-sm text-muted-foreground">
                {detail}
            </div>
        </div>
    );
}

/**
 * Where you are, as dots and words: "Card 2 of 3", or "Round 2 of 5" with
 * the number in pencil, as a step number.
 */
export function StepDots({
    current,
    total,
    noun,
    pencil = false,
}: {
    /** Zero-based. */
    current: number;
    total: number;
    noun: string;
    pencil?: boolean;
}) {
    return (
        <div
            role="progressbar"
            aria-label={`${noun} ${current + 1} of ${total}`}
            aria-valuemin={1}
            aria-valuemax={total}
            aria-valuenow={current + 1}
            className="flex items-center gap-2 text-sm text-muted-foreground"
        >
            {total <= 12 && (
                <span aria-hidden="true" className="flex items-center gap-1.5">
                    {Array.from({ length: total }, (_, index) => (
                        <span
                            key={index}
                            className={cn(
                                'size-2 rounded-full border-[1.5px] border-primary',
                                index <= current && 'bg-primary',
                            )}
                        />
                    ))}
                </span>
            )}
            <span aria-hidden="true" className="whitespace-nowrap tabular-nums">
                {noun}{' '}
                <span
                    className={cn(
                        pencil &&
                            'font-pencil text-lg leading-none text-word-wrong',
                    )}
                >
                    {current + 1}
                </span>{' '}
                of {total}
            </span>
        </div>
    );
}

/** A key to press, drawn as a keycap. */
export function Key({ children }: { children: ReactNode }) {
    return (
        <kbd className="inline-block min-w-6 rounded-sm border border-b-2 bg-card px-1.5 text-center font-sans text-xs text-foreground">
            {children}
        </kbd>
    );
}

/** Shortcut hints, shown as keycaps under the card. */
export function KeyHints({ hints }: { hints: [string, string][] }) {
    return (
        <p className="flex flex-wrap items-center justify-center gap-x-5 gap-y-2 text-sm text-muted-foreground">
            {hints.map(([key, action]) => (
                <span key={key} className="inline-flex items-center gap-1.5">
                    <Key>{key}</Key>
                    {action}
                </span>
            ))}
        </p>
    );
}

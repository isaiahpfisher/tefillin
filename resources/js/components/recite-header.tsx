import { Link } from '@inertiajs/react';
import { ArrowLeft, BookOpen, Mic } from 'lucide-react';
import type { ReactNode } from 'react';
import { MemoryBar, progressText } from '@/components/memory-bar';
import type { Progress } from '@/components/memory-bar';
import { Button } from '@/components/ui/button';
import { show as learn } from '@/routes/learn';
import { index as library } from '@/routes/library';
import { create as recite } from '@/routes/recitations';

type Noun = 'verse' | 'card';

const plural = (count: number, noun: Noun) =>
    `${count} ${count === 1 ? noun : `${noun}s`}`;

// The top of a chapter or text: how far along it is, and the one thing to do
// next, with the alternatives beside it.
export function ReciteHeader({
    title,
    subtitle,
    progress,
    all,
    due,
    fresh,
    noun,
    scope,
    actions,
}: {
    title: string;
    subtitle: string;
    progress: Progress;
    /** Everything, in order, if it can be recited in one go. */
    all?: number[];
    /** What's due, in order. */
    due?: number[];
    /** What's never been recited, in order, to learn first. */
    fresh?: number[];
    noun: Noun;
    /** The sections the buttons are for, when a text has several. */
    scope?: { due?: string; fresh?: string };
    /** The page's ⋯ menu, beside the way back. */
    actions?: ReactNode;
}) {
    return (
        <div className="space-y-5">
            <div className="flex items-center justify-between gap-3">
                <Link
                    href={library()}
                    className="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-4" />
                    Library
                </Link>
                {actions}
            </div>

            <div className="space-y-1">
                <h1 className="font-display text-4xl text-pretty">{title}</h1>
                <p className="text-sm text-muted-foreground">{subtitle}</p>
            </div>

            <div className="space-y-1.5">
                <MemoryBar progress={progress} className="h-2" />
                <p className="text-sm text-muted-foreground">
                    {progressText(progress) || plural(progress.items, noun)}
                </p>
            </div>

            {all && due && (
                <ReciteButtons
                    all={all}
                    due={due}
                    fresh={fresh}
                    noun={noun}
                    scope={scope}
                />
            )}
        </div>
    );
}

/**
 * One main button: review what's due, or else learn the next new one, or
 * else recite it all. Reciting all of it is there too, less loudly, unless
 * `all` is empty (a text in sections, where each section recites alone).
 */
export function ReciteButtons({
    all,
    due,
    fresh = [],
    noun,
    scope,
}: {
    all: number[];
    due: number[];
    fresh?: number[];
    noun: Noun;
    /** Sections named on the buttons, such as "in Questions 1–10". */
    scope?: { due?: string; fresh?: string };
}) {
    const where = (title?: string) => (title ? ` in ${title}` : '');
    const reciteAll = (
        <Link href={recite({ query: { units: all } })}>
            <Mic />
            {all.length === 1 ? 'Recite it' : `Recite all ${all.length}`}
        </Link>
    );
    const learnNext =
        fresh.length > 0 ? (
            <Link href={learn({ query: { units: fresh.slice(0, 1) } })}>
                <BookOpen />
                {all.length === 1
                    ? 'Learn it'
                    : `Learn the next new ${noun}${where(scope?.fresh)}`}
            </Link>
        ) : null;

    if (due.length > 0) {
        return (
            <div className="flex flex-wrap gap-3">
                <Button asChild size="lg">
                    <Link href={recite({ query: { units: due } })}>
                        <Mic />
                        Review {due.length} due{where(scope?.due)}
                    </Link>
                </Button>
                {learnNext && (
                    <Button asChild size="lg" variant="outline">
                        {learnNext}
                    </Button>
                )}
                {due.length < all.length && all.length > 0 && (
                    <Button asChild size="lg" variant="ghost">
                        {reciteAll}
                    </Button>
                )}
            </div>
        );
    }

    if (learnNext) {
        return (
            <div className="flex flex-wrap gap-3">
                <Button asChild size="lg">
                    {learnNext}
                </Button>
                {all.length > 0 && (
                    <Button asChild size="lg" variant="outline">
                        {reciteAll}
                    </Button>
                )}
            </div>
        );
    }

    if (all.length === 0) {
        return null;
    }

    return (
        <div className="flex flex-wrap gap-3">
            <Button asChild size="lg">
                {reciteAll}
            </Button>
        </div>
    );
}

/** A section's single, quiet action, for its one-line header. */
export function SectionAction({
    title,
    all,
    due,
    fresh,
    noun,
}: {
    title: string;
    all: number[];
    due: number[];
    fresh: number[];
    noun: Noun;
}) {
    if (due.length > 0) {
        return (
            <Button asChild size="sm" variant="ghost">
                <Link
                    href={recite({ query: { units: due } })}
                    aria-label={`Review ${plural(due.length, noun)} due in ${title}`}
                >
                    <Mic />
                    Review {due.length} due
                </Link>
            </Button>
        );
    }

    if (fresh.length > 0) {
        return (
            <Button asChild size="sm" variant="ghost">
                <Link
                    href={learn({ query: { units: fresh.slice(0, 1) } })}
                    aria-label={`Learn the next new ${noun} in ${title}`}
                >
                    <BookOpen />
                    Learn
                </Link>
            </Button>
        );
    }

    return (
        <Button asChild size="sm" variant="ghost">
            <Link
                href={recite({ query: { units: all } })}
                aria-label={`Recite all of ${title}`}
            >
                <Mic />
                Recite
            </Link>
        </Button>
    );
}

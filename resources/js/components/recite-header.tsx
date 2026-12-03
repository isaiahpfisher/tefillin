import { Link } from '@inertiajs/react';
import { ArrowLeft, Mic } from 'lucide-react';
import type { ReactNode } from 'react';
import { DueBadge, MemoryBar, progressText } from '@/components/memory-bar';
import type { Progress } from '@/components/memory-bar';
import { Button } from '@/components/ui/button';
import { index as library } from '@/routes/library';
import { create as recite } from '@/routes/recitations';

// The top of a chapter or text: how far along it is, and one click to recite
// all of it, or only what's due.
export function ReciteHeader({
    title,
    subtitle,
    progress,
    all,
    due,
    noun,
    actions,
}: {
    title: string;
    subtitle: string;
    progress: Progress;
    /** Everything, in order, if it can be recited in one go. */
    all?: number[];
    /** What's due, in order. */
    due?: number[];
    noun: 'verse' | 'card';
    actions?: ReactNode;
}) {
    const plural = (count: number) =>
        `${count} ${count === 1 ? noun : `${noun}s`}`;

    return (
        <div className="space-y-5">
            <Link
                href={library()}
                className="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
            >
                <ArrowLeft className="size-4" />
                Library
            </Link>

            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="min-w-0">
                    <h1 className="font-display text-4xl text-pretty">
                        {title}
                    </h1>
                    <p className="mt-1 font-reference text-sm text-muted-foreground">
                        {subtitle}
                    </p>
                </div>
                {actions}
            </div>

            <div className="space-y-1.5">
                <MemoryBar progress={progress} className="h-2" />
                <p className="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted-foreground">
                    <span>
                        {progressText(progress) || plural(progress.items)}
                    </span>
                    <DueBadge due={progress.due} />
                </p>
            </div>

            {all && due && <ReciteButtons all={all} due={due} noun={noun} />}
        </div>
    );
}

export function ReciteButtons({
    all,
    due,
    noun,
    size = 'lg',
}: {
    all: number[];
    due: number[];
    noun: 'verse' | 'card';
    size?: 'lg' | 'default';
}) {
    const plural = (count: number) =>
        `${count} ${count === 1 ? noun : `${noun}s`}`;

    return (
        <div className="flex flex-wrap gap-3">
            {due.length > 0 && due.length < all.length && (
                <Button asChild size={size}>
                    <Link href={recite({ query: { units: due } })}>
                        <Mic />
                        Recite the {plural(due.length)} due
                    </Link>
                </Button>
            )}
            <Button
                asChild
                size={size}
                variant={
                    due.length > 0 && due.length < all.length
                        ? 'outline'
                        : 'default'
                }
            >
                <Link href={recite({ query: { units: all } })}>
                    <Mic />
                    {all.length === 1
                        ? 'Recite it'
                        : `Recite all ${all.length}`}
                </Link>
            </Button>
        </div>
    );
}

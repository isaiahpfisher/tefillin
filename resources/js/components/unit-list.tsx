import { Link } from '@inertiajs/react';
import { Eye, EyeOff, Mic, X } from 'lucide-react';
import { useState } from 'react';
import { DueLabel } from '@/components/due-label';
import { ItemActions } from '@/components/item-actions';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';
import { unit as history } from '@/routes/history';
import { create as recite } from '@/routes/recitations';

export type ListedUnit = {
    id: number;
    /** A verse number, or a card's place in its section. */
    number: number;
    prompt: string | null;
    text: string | null;
    status: 'new' | 'learning' | 'memorized';
    due_on: string | null;
    is_due: boolean;
    last_score: number | null;
};

/**
 * Verses or cards, each to recite alone or picked together. The text can be
 * hidden, to test yourself before reciting.
 */
export function UnitList({
    units,
    noun,
    threshold,
    removeUrl,
}: {
    units: ListedUnit[];
    noun: 'verse' | 'card';
    threshold: number;
    /** Where to remove one, if they can be removed one at a time. */
    removeUrl?: (unit: ListedUnit) => string;
}) {
    const [hidden, setHidden] = useState(false);
    const [picked, setPicked] = useState<number[]>([]);
    const ordered = units.filter((unit) => picked.includes(unit.id));

    const toggle = (id: number, on: boolean) =>
        setPicked((current) =>
            on ? [...current, id] : current.filter((other) => other !== id),
        );

    return (
        <div className="space-y-2">
            <div className="flex items-center justify-between gap-3">
                <p className="text-sm text-muted-foreground">
                    Tick a few to recite them together.
                </p>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={() => setHidden((value) => !value)}
                    aria-pressed={hidden}
                >
                    {hidden ? <Eye /> : <EyeOff />}
                    {hidden ? 'Show text' : 'Hide text'}
                </Button>
            </div>

            <ol className="divide-y rounded-lg border bg-card">
                {units.map((unit) => {
                    const name =
                        noun === 'verse'
                            ? `verse ${unit.number}`
                            : (unit.prompt ?? `card ${unit.number}`);

                    return (
                        <li
                            key={unit.id}
                            className={cn(
                                'grid grid-cols-[auto_1fr] gap-x-3 gap-y-2 px-4 py-3 sm:grid-cols-[auto_1fr_auto] sm:gap-x-4',
                                picked.includes(unit.id) && 'bg-accent/50',
                            )}
                        >
                            <div className="flex items-start gap-3 pt-1">
                                <Checkbox
                                    checked={picked.includes(unit.id)}
                                    onCheckedChange={(checked) =>
                                        toggle(unit.id, checked === true)
                                    }
                                    aria-label={`Pick ${name}`}
                                />
                                <span className="w-6 font-reference text-sm text-muted-foreground tabular-nums">
                                    {unit.number}
                                </span>
                            </div>

                            <div className="min-w-0">
                                {unit.prompt && (
                                    <p className="font-semibold">
                                        {unit.prompt}
                                    </p>
                                )}
                                <UnitText unit={unit} hidden={hidden} />
                            </div>

                            <div className="col-start-2 flex flex-wrap items-center gap-x-3 gap-y-1 sm:col-start-3 sm:justify-end sm:self-start">
                                {unit.last_score !== null && (
                                    <span
                                        title="Last score"
                                        className={cn(
                                            'font-pencil text-lg leading-none tabular-nums',
                                            unit.last_score >= threshold
                                                ? 'text-grade-easy'
                                                : 'text-word-wrong',
                                        )}
                                    >
                                        <span className="sr-only">
                                            Last score{' '}
                                        </span>
                                        {unit.last_score}%
                                    </span>
                                )}
                                <DueLabel
                                    dueOn={unit.due_on}
                                    isDue={unit.is_due}
                                />
                                <Button asChild size="sm" variant="outline">
                                    <Link
                                        aria-label={`Recite ${name}`}
                                        href={recite({
                                            query: { units: [unit.id] },
                                        })}
                                    >
                                        Recite
                                    </Link>
                                </Button>
                                {removeUrl ? (
                                    <ItemActions
                                        label={capitalize(name)}
                                        removeUrl={removeUrl(unit)}
                                    >
                                        {unit.due_on && (
                                            <DropdownMenuItem asChild>
                                                <Link href={history(unit.id)}>
                                                    History
                                                </Link>
                                            </DropdownMenuItem>
                                        )}
                                    </ItemActions>
                                ) : (
                                    unit.due_on && (
                                        <Link
                                            href={history(unit.id)}
                                            aria-label={`History of ${name}`}
                                            className="text-sm text-muted-foreground underline underline-offset-4 hover:text-foreground"
                                        >
                                            History
                                        </Link>
                                    )
                                )}
                            </div>
                        </li>
                    );
                })}
            </ol>

            {ordered.length > 0 && (
                <div className="sticky bottom-3 z-10 flex flex-wrap items-center justify-between gap-3 rounded-lg border bg-card px-4 py-3 shadow-lg">
                    <span className="text-sm font-medium">
                        {ordered.length}{' '}
                        {ordered.length === 1 ? noun : `${noun}s`} picked
                    </span>
                    <span className="flex gap-2">
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() => setPicked([])}
                        >
                            <X />
                            Clear
                        </Button>
                        <Button asChild size="sm">
                            <Link
                                href={recite({
                                    query: {
                                        units: ordered.map((unit) => unit.id),
                                    },
                                })}
                            >
                                <Mic />
                                Recite these
                            </Link>
                        </Button>
                    </span>
                </div>
            )}
        </div>
    );
}

function UnitText({ unit, hidden }: { unit: ListedUnit; hidden: boolean }) {
    if (unit.text === null) {
        return (
            <p className="text-sm text-muted-foreground">
                The text couldn’t be loaded right now.
            </p>
        );
    }

    if (hidden) {
        return (
            <p
                aria-label="Text hidden"
                className="font-scripture text-lg leading-relaxed text-muted-foreground select-none"
            >
                {/* Only the first letter of each word, a classic way to test yourself. */}
                {unit.text
                    .split(/\s+/)
                    .map((word) => word.replace(/(\p{L})[\p{L}’']*/u, '$1·'))
                    .join(' ')}
            </p>
        );
    }

    return (
        <p
            className={cn(
                'font-scripture leading-relaxed',
                unit.prompt ? 'text-base text-muted-foreground' : 'text-lg',
            )}
        >
            {unit.text}
        </p>
    );
}

function capitalize(text: string) {
    return text.charAt(0).toUpperCase() + text.slice(1);
}

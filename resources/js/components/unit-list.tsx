import { Link } from '@inertiajs/react';
import {
    BookOpen,
    CheckSquare,
    Eye,
    EyeOff,
    History,
    Mic,
    X,
} from 'lucide-react';
import { useState } from 'react';
import { DueLabel } from '@/components/due-label';
import { ItemActions } from '@/components/item-actions';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { initial } from '@/lib/fade';
import { cn } from '@/lib/utils';
import { unit as history } from '@/routes/history';
import { show as learn } from '@/routes/learn';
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

/** How the lists on a page are shown: picking several, and first letters only. */
export type ListView = { selecting: boolean; firstLetters: boolean };

export function useListView() {
    return useState<ListView>({ selecting: false, firstLetters: false });
}

/**
 * The two ways to change the lists on a page: "Select…" shows checkboxes to
 * learn or recite several together, and "First letters" hides the text for
 * testing yourself.
 */
export function ListToolbar({
    view,
    onChange,
    noun,
}: {
    view: ListView;
    onChange: (view: ListView) => void;
    noun: 'verse' | 'card';
}) {
    return (
        <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    aria-pressed={view.selecting}
                    onClick={() =>
                        onChange({ ...view, selecting: !view.selecting })
                    }
                >
                    {view.selecting ? <X /> : <CheckSquare />}
                    {view.selecting ? 'Done selecting' : 'Select…'}
                </Button>
                {view.selecting && (
                    <p className="text-sm text-muted-foreground">
                        Tick a few {noun}s to learn or recite them together.
                    </p>
                )}
            </div>
            <Button
                type="button"
                variant="ghost"
                size="sm"
                aria-pressed={view.firstLetters}
                onClick={() =>
                    onChange({ ...view, firstLetters: !view.firstLetters })
                }
            >
                {view.firstLetters ? <Eye /> : <EyeOff />}
                {view.firstLetters ? 'Show all the text' : 'First letters'}
            </Button>
        </div>
    );
}

/**
 * Verses or cards, each with its status and the one thing to do next: Learn
 * when it's new, Recite when it's due, nothing while it rests. Everything
 * else is in its ⋯ menu.
 */
export function UnitList({
    units,
    noun,
    view,
    removeUrl,
}: {
    units: ListedUnit[];
    noun: 'verse' | 'card';
    view: ListView;
    /** Where to remove one, if they can be removed one at a time. */
    removeUrl?: (unit: ListedUnit) => string;
}) {
    const [picked, setPicked] = useState<number[]>([]);
    const chosen = view.selecting
        ? units.filter((unit) => picked.includes(unit.id))
        : [];

    const toggle = (id: number, on: boolean) =>
        setPicked((current) =>
            on ? [...current, id] : current.filter((other) => other !== id),
        );

    return (
        <div className="space-y-2">
            <ol className="divide-y rounded-lg border bg-card">
                {units.map((unit) => (
                    <UnitRow
                        key={unit.id}
                        unit={unit}
                        noun={noun}
                        firstLetters={view.firstLetters}
                        selecting={view.selecting}
                        picked={picked.includes(unit.id)}
                        onPick={(on) => toggle(unit.id, on)}
                        removeUrl={removeUrl?.(unit)}
                    />
                ))}
            </ol>

            {chosen.length > 0 && (
                <div className="sticky bottom-3 z-10 flex flex-wrap items-center justify-between gap-3 rounded-lg border bg-card px-4 py-3 shadow-lg">
                    <span className="text-sm font-medium">
                        {chosen.length}{' '}
                        {chosen.length === 1 ? noun : `${noun}s`} picked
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
                        <Button asChild size="sm" variant="outline">
                            <Link
                                href={learn({
                                    query: {
                                        units: chosen.map((unit) => unit.id),
                                    },
                                })}
                            >
                                <BookOpen />
                                Learn these
                            </Link>
                        </Button>
                        <Button asChild size="sm">
                            <Link
                                href={recite({
                                    query: {
                                        units: chosen.map((unit) => unit.id),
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

function UnitRow({
    unit,
    noun,
    firstLetters,
    selecting,
    picked,
    onPick,
    removeUrl,
}: {
    unit: ListedUnit;
    noun: 'verse' | 'card';
    firstLetters: boolean;
    selecting: boolean;
    picked: boolean;
    onPick: (on: boolean) => void;
    removeUrl?: string;
}) {
    const name =
        noun === 'verse'
            ? `verse ${unit.number}`
            : (unit.prompt ?? `card ${unit.number}`);
    const isNew = unit.status === 'new';
    const learnHref = learn({ query: { units: [unit.id] } });
    const reciteHref = recite({ query: { units: [unit.id] } });

    return (
        <li
            className={cn(
                'grid grid-cols-[auto_1fr] gap-x-3 gap-y-2 px-4 py-3 sm:grid-cols-[auto_1fr_auto] sm:gap-x-4',
                selecting && picked && 'bg-accent/50',
            )}
        >
            <div className="flex items-start gap-3 pt-1">
                {selecting && (
                    <Checkbox
                        checked={picked}
                        onCheckedChange={(checked) => onPick(checked === true)}
                        aria-label={`Pick ${name}`}
                    />
                )}
                <span className="w-6 text-sm text-muted-foreground tabular-nums">
                    {unit.number}
                </span>
            </div>

            <div className="min-w-0">
                {unit.prompt && <p className="font-semibold">{unit.prompt}</p>}
                <UnitText unit={unit} firstLetters={firstLetters} />
            </div>

            {/* Fixed columns on wide screens, so chips and buttons line up. */}
            <div className="col-start-2 flex items-center gap-2 sm:col-start-3 sm:grid sm:w-60 sm:grid-cols-[1fr_5rem_2rem] sm:self-start">
                <DueLabel
                    dueOn={unit.due_on}
                    isDue={unit.is_due}
                    className="sm:justify-self-end"
                />
                <span className="sm:justify-self-end">
                    {isNew ? (
                        <Button asChild size="sm">
                            <Link aria-label={`Learn ${name}`} href={learnHref}>
                                Learn
                            </Link>
                        </Button>
                    ) : (
                        unit.is_due && (
                            <Button asChild size="sm">
                                <Link
                                    aria-label={`Recite ${name}`}
                                    href={reciteHref}
                                >
                                    Recite
                                </Link>
                            </Button>
                        )
                    )}
                </span>
                <ItemActions label={capitalize(name)} removeUrl={removeUrl}>
                    {!unit.is_due && (
                        <DropdownMenuItem asChild>
                            <Link href={reciteHref}>
                                <Mic />
                                {isNew
                                    ? 'Recite without learning'
                                    : 'Recite anyway'}
                            </Link>
                        </DropdownMenuItem>
                    )}
                    {!isNew && (
                        <DropdownMenuItem asChild>
                            <Link href={learnHref}>
                                <BookOpen />
                                Learn again
                            </Link>
                        </DropdownMenuItem>
                    )}
                    {unit.due_on && (
                        <DropdownMenuItem asChild>
                            <Link href={history(unit.id)}>
                                <History />
                                History
                            </Link>
                        </DropdownMenuItem>
                    )}
                </ItemActions>
            </div>
        </li>
    );
}

function UnitText({
    unit,
    firstLetters,
}: {
    unit: ListedUnit;
    firstLetters: boolean;
}) {
    if (unit.text === null) {
        return (
            <p className="text-sm text-muted-foreground">
                The text couldn’t be loaded right now.
            </p>
        );
    }

    if (firstLetters) {
        return (
            <p
                aria-label="First letters only"
                className="font-scripture text-lg leading-relaxed text-muted-foreground select-none"
            >
                {/* Only the first letter of each word, a classic way to test yourself. */}
                {unit.text.split(/\s+/).map(initial).join(' ')}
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

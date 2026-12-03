import { Head, Link, router } from '@inertiajs/react';
import { BookOpen, Flame, Mic, Plus } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { add, index as library, store as addVerses } from '@/routes/library';
import { storeStarter } from '@/routes/documents';
import { create as recite } from '@/routes/recitations';

type DueItem = {
    key: string;
    title: string;
    detail: string;
    kind: 'verse' | 'card';
    count: number;
    query: { units: number[] };
};

type Stats = {
    streak: number;
    memorized: number;
    total: number;
    today: number;
};

export default function Dashboard({
    date,
    items,
    has_library,
    exhausted,
    stats,
    translation_id,
}: {
    date: string;
    items: DueItem[];
    has_library: boolean;
    exhausted: boolean;
    stats: Stats;
    translation_id: number | null;
}) {
    const [first, ...rest] = items;
    const due = items.reduce((total, item) => total + item.count, 0);

    return (
        <>
            <Head title="Today" />

            <div className="w-full space-y-8 p-4 sm:p-6">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="font-display text-4xl">Today</h1>
                        <p className="mt-1 font-reference text-sm text-muted-foreground">
                            {date}
                        </p>
                    </div>
                    {has_library && <StatRow stats={stats} />}
                </div>

                {exhausted && items.length > 0 && (
                    <p role="status" className="text-destructive-foreground">
                        You’ve used today’s transcription allowance. Recitation
                        can start again after it resets at 4:00 AM.
                    </p>
                )}

                {first ? (
                    <>
                        <UpNext
                            item={first}
                            due={due}
                            behind={rest.length}
                            exhausted={exhausted}
                        />

                        {rest.length > 0 && (
                            <section>
                                <h2 className="mb-2 font-semibold">Then</h2>
                                <ul className="divide-y rounded-lg border bg-card">
                                    {rest.map((item) => (
                                        <DueRow
                                            key={item.key}
                                            item={item}
                                            exhausted={exhausted}
                                        />
                                    ))}
                                </ul>
                            </section>
                        )}
                    </>
                ) : has_library ? (
                    <CaughtUp today={stats.today} />
                ) : (
                    <FirstSteps translationId={translation_id} />
                )}
            </div>
        </>
    );
}

function StatRow({ stats }: { stats: Stats }) {
    return (
        <dl className="flex gap-6 text-sm">
            <div>
                <dt className="text-muted-foreground">Streak</dt>
                <dd className="flex items-center gap-1 font-display text-2xl">
                    <Flame
                        aria-hidden="true"
                        className={cn(
                            'size-5',
                            stats.streak > 0
                                ? 'text-word-wrong'
                                : 'text-muted-foreground',
                        )}
                    />
                    {stats.streak}
                    <span className="sr-only">
                        {stats.streak === 1 ? 'day' : 'days'}
                    </span>
                </dd>
            </div>
            <div>
                <dt className="text-muted-foreground">Memorized</dt>
                <dd className="font-display text-2xl">
                    {stats.memorized}
                    <span className="text-base text-muted-foreground">
                        {' '}
                        / {stats.total}
                    </span>
                </dd>
            </div>
        </dl>
    );
}

// The next thing to recite, on top of a little stack of everything else due.
function UpNext({
    item,
    due,
    behind,
    exhausted,
}: {
    item: DueItem;
    due: number;
    behind: number;
    exhausted: boolean;
}) {
    const href = recite({ query: { ...item.query, start: 1 } });

    return (
        <section aria-labelledby="up-next" className="relative pt-3 pb-2">
            {/* The rest of today's stack, peeking out behind. */}
            {behind > 0 && (
                <div
                    aria-hidden="true"
                    className="absolute inset-x-3 top-0 bottom-4 rotate-2 rounded-lg border bg-card shadow-md"
                />
            )}
            {behind > 1 && (
                <div
                    aria-hidden="true"
                    className="absolute inset-x-6 -top-2 bottom-6 -rotate-1 rounded-lg border bg-card shadow-sm"
                />
            )}

            <article className="relative rounded-lg border bg-card px-5 pt-5 pb-6 shadow-lg sm:px-8">
                <div className="flex items-baseline justify-between gap-3 border-b-2 border-word-wrong pb-2 font-reference text-sm">
                    <span id="up-next">Up next</span>
                    <span className="text-muted-foreground">
                        {due} due today
                    </span>
                </div>
                <h2 className="mt-6 font-display text-3xl text-pretty sm:text-4xl">
                    {item.title}
                </h2>
                <p className="mt-1 text-muted-foreground">{item.detail}</p>
                <div className="mt-6 flex flex-wrap items-center gap-3">
                    {exhausted ? (
                        <Button size="lg" disabled>
                            <Mic />
                            Start reciting
                        </Button>
                    ) : (
                        <Button size="lg" asChild>
                            <Link href={href}>
                                <Mic />
                                Start reciting
                            </Link>
                        </Button>
                    )}
                    <span className="text-sm text-muted-foreground">
                        From memory, out loud. You’ll see your marks after.
                    </span>
                </div>
            </article>
        </section>
    );
}

function DueRow({ item, exhausted }: { item: DueItem; exhausted: boolean }) {
    return (
        <li className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3">
            <div className="min-w-0">
                <p className="font-semibold">{item.title}</p>
                <p className="text-sm text-muted-foreground">{item.detail}</p>
            </div>
            {exhausted ? (
                <Button variant="outline" disabled>
                    Recite
                </Button>
            ) : (
                <Button variant="outline" asChild>
                    <Link
                        aria-label={`Recite ${item.title}`}
                        href={recite({ query: { ...item.query, start: 1 } })}
                    >
                        Recite
                    </Link>
                </Button>
            )}
        </li>
    );
}

function CaughtUp({ today }: { today: number }) {
    return (
        <section className="rounded-lg border bg-card p-8 text-center">
            <p className="font-display text-3xl">You’re all caught up.</p>
            <p className="mx-auto mt-2 max-w-md text-muted-foreground">
                {today > 0
                    ? `You recited ${today} ${today === 1 ? 'verse or card' : 'verses and cards'} today. Come back tomorrow, or keep practicing anything in your library.`
                    : 'Nothing is due today. Anything you practice from your library still counts.'}
            </p>
            <div className="mt-5 flex flex-wrap justify-center gap-3">
                <Button asChild>
                    <Link href={library()}>
                        <BookOpen />
                        Practice from your library
                    </Link>
                </Button>
                <Button asChild variant="outline">
                    <Link href={add()}>
                        <Plus />
                        Add something new
                    </Link>
                </Button>
            </div>
        </section>
    );
}

const firstVerses = [
    {
        references: 'Psalm 23',
        label: 'Psalm 23',
        detail: 'The Lord is my shepherd · 6 verses',
    },
    {
        references: 'John 3:16',
        label: 'John 3:16',
        detail: 'For God so loved the world · 1 verse',
    },
    {
        references: 'Philippians 4:6-7',
        label: 'Philippians 4:6–7',
        detail: 'Be careful for nothing · 2 verses',
    },
];

// An empty library: one click to something worth learning.
function FirstSteps({ translationId }: { translationId: number | null }) {
    const [adding, setAdding] = useState<string | null>(null);

    const addVerse = (references: string) => {
        if (translationId === null) {
            return;
        }

        setAdding(references);
        router.post(
            addVerses(),
            { translation_id: translationId, references },
            { onFinish: () => setAdding(null) },
        );
    };

    const addCreed = () => {
        setAdding('creed');
        router.post(
            storeStarter(),
            { starter: 'apostles-creed' },
            { onFinish: () => setAdding(null) },
        );
    };

    return (
        <section className="space-y-5">
            <div>
                <h2 className="font-display text-3xl text-pretty">
                    Start with one passage.
                </h2>
                <p className="mt-2 text-muted-foreground">
                    Pick something to learn. You’ll recite it from memory, out
                    loud, and see what you missed.
                </p>
            </div>

            <ol className="grid gap-3 sm:grid-cols-2">
                {firstVerses.map((verse) => (
                    <li key={verse.references}>
                        <StarterButton
                            title={verse.label}
                            detail={verse.detail}
                            busy={adding === verse.references}
                            disabled={adding !== null || translationId === null}
                            onClick={() => addVerse(verse.references)}
                        />
                    </li>
                ))}
                <li>
                    <StarterButton
                        title="The Apostles’ Creed"
                        detail="I believe in God the Father · 3 parts"
                        busy={adding === 'creed'}
                        disabled={adding !== null}
                        onClick={addCreed}
                    />
                </li>
            </ol>

            <p className="text-sm text-muted-foreground">
                Or{' '}
                <Link
                    href={add()}
                    className="font-medium text-foreground underline underline-offset-4"
                >
                    choose any verse, creed, or your own text
                </Link>
                .
            </p>
        </section>
    );
}

function StarterButton({
    title,
    detail,
    busy,
    disabled,
    onClick,
}: {
    title: string;
    detail: string;
    busy: boolean;
    disabled: boolean;
    onClick: () => void;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            disabled={disabled}
            className="group flex w-full items-center justify-between gap-4 rounded-lg border bg-card px-4 py-3 text-left transition-colors hover:bg-accent disabled:opacity-60"
        >
            <span className="min-w-0">
                <span className="block font-reference">{title}</span>
                <span className="block text-sm text-muted-foreground">
                    {detail}
                </span>
            </span>
            {busy ? (
                <Spinner />
            ) : (
                <Plus className="size-5 shrink-0 text-muted-foreground group-hover:text-foreground" />
            )}
        </button>
    );
}

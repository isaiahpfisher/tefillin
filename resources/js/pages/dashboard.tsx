import { Head, Link, router } from '@inertiajs/react';
import { BookOpen, Flame, Mic, Plus } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { add, index as library, store as addVerses } from '@/routes/library';
import { storeStarter } from '@/routes/documents';
import { show as learn } from '@/routes/learn';
import { edit as practiceSettings } from '@/routes/practice';
import { create as recite } from '@/routes/recitations';

type Run = {
    key: string;
    title: string;
    detail: string;
    /** Where it's from: "Psalm 23 · KJV", or a text and its section. */
    source: string;
    /** Exactly what: "Psalm 23:1–4", "Cards 1–4", or one card's question. */
    label: string;
    kind: 'verse' | 'card';
    count: number;
    query: { units: number[] };
};

type Step = Run & { learning: boolean };

type Stats = {
    streak: number;
    memorized: number;
    total: number;
    today: number;
    today_average: number | null;
};

export default function Dashboard({
    date,
    items,
    learn: toLearn,
    more_reviews,
    more_new,
    new_per_day,
    next_new,
    has_library,
    exhausted,
    stats,
    translation_id,
}: {
    date: string;
    items: Run[];
    learn: Run[];
    more_reviews: number;
    more_new: number;
    new_per_day: number;
    next_new: Run | null;
    has_library: boolean;
    exhausted: boolean;
    stats: Stats;
    translation_id: number | null;
}) {
    // Today's plan, in order: reviews, then new verses or cards to learn (§7.1).
    const steps: Step[] = [
        ...items.map((item) => ({ ...item, learning: false })),
        ...toLearn.map((item) => ({ ...item, learning: true })),
    ];

    return (
        <>
            <Head title="Today" />

            <div className="w-full space-y-8 p-4 sm:p-6">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="font-display text-4xl">Today</h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {date}
                        </p>
                    </div>
                    {has_library && <StatRow stats={stats} />}
                </div>

                {exhausted && items.length > 0 && (
                    <p role="status" className="text-destructive-foreground">
                        You’ve used today’s transcription allowance. Recitation
                        can start again after it resets at 4:00 AM. You can
                        still learn new verses by reading them aloud.
                    </p>
                )}

                {steps.length > 0 ? (
                    <TodaysPractice
                        steps={steps}
                        reviews={items.reduce(
                            (sum, item) => sum + item.count,
                            0,
                        )}
                        fresh={toLearn.reduce(
                            (sum, item) => sum + item.count,
                            0,
                        )}
                        moreReviews={more_reviews}
                        moreNew={more_new}
                        newPerDay={new_per_day}
                        exhausted={exhausted}
                    />
                ) : has_library ? (
                    <DoneForToday stats={stats} nextNew={next_new} />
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
                                ? 'text-grade-hard'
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
                    <span className="font-sans text-sm text-muted-foreground">
                        {' '}
                        of {stats.total}{' '}
                        {stats.total === 1
                            ? 'verse or card'
                            : 'verses and cards'}
                    </span>
                </dd>
            </div>
        </dl>
    );
}

/** Runs of steps from the same source, in order, numbered across the day. */
function bySource(steps: Step[]) {
    const groups: { source: string; start: number; steps: Step[] }[] = [];

    steps.forEach((step, index) => {
        const last = groups.at(-1);

        if (last && last.source === step.source) {
            last.steps.push(step);
        } else {
            groups.push({ source: step.source, start: index, steps: [step] });
        }
    });

    return groups;
}

function stepHref(step: Run & { learning: boolean }) {
    return step.learning
        ? learn({ query: step.query })
        : recite({ query: { ...step.query, start: 1 } });
}

// The whole day as one plan behind one button: reviews, then learning.
// Each results screen leads straight on to the next step (§7.1).
function TodaysPractice({
    steps,
    reviews,
    fresh,
    moreReviews,
    moreNew,
    newPerDay,
    exhausted,
}: {
    steps: Step[];
    reviews: number;
    fresh: number;
    moreReviews: number;
    moreNew: number;
    newPerDay: number;
    exhausted: boolean;
}) {
    // Reviews can't start once the allowance is used, but learning can.
    const first = steps.find((step) => !exhausted || step.learning);
    const summary = [
        reviews > 0 && `${reviews} to review`,
        fresh > 0 && `${fresh} new`,
    ]
        .filter(Boolean)
        .join(' · ');

    return (
        <section aria-labelledby="todays-practice" className="space-y-4">
            <div className="relative pt-3 pb-2">
                {/* The rest of today's stack, peeking out behind. */}
                {steps.length > 1 && (
                    <div
                        aria-hidden="true"
                        className="absolute inset-x-3 top-0 bottom-4 rotate-1 rounded-lg border bg-card shadow-md"
                    />
                )}

                <article className="relative rounded-lg border bg-card px-5 pt-5 pb-6 shadow-lg sm:px-8">
                    <div className="flex items-baseline justify-between gap-3 border-b-2 border-word-wrong pb-2">
                        <h2 id="todays-practice" className="font-semibold">
                            Today’s practice
                        </h2>
                        <span className="text-sm text-muted-foreground">
                            {summary}
                        </span>
                    </div>

                    {/* Steps in a row from the same chapter or text share a heading. */}
                    <div className="mt-2 divide-y divide-rule">
                        {bySource(steps).map(
                            ({ source, start, steps: group }) => (
                                <div
                                    key={`${start}-${source}`}
                                    className="py-3"
                                >
                                    <p className="pl-9 text-sm text-muted-foreground">
                                        {source}
                                    </p>
                                    <ol start={start + 1}>
                                        {group.map((step, offset) => (
                                            <li
                                                key={`${step.learning ? 'learn' : 'review'}-${step.key}`}
                                                className="flex items-center gap-4 pt-2"
                                            >
                                                <span
                                                    aria-hidden="true"
                                                    className="w-5 shrink-0 text-center font-pencil text-xl text-word-wrong"
                                                >
                                                    {start + offset + 1}
                                                </span>
                                                <div className="min-w-0 flex-1">
                                                    <Link
                                                        href={stepHref(step)}
                                                        className="font-semibold text-pretty underline-offset-4 hover:underline"
                                                        aria-label={`${step.learning ? 'Learn' : 'Review'} ${step.label}, ${step.source}`}
                                                    >
                                                        {step.label}
                                                    </Link>
                                                    <p className="text-sm text-muted-foreground">
                                                        {step.learning
                                                            ? 'Learn it, then recite it'
                                                            : step.count === 1
                                                              ? 'Review'
                                                              : `Review all ${step.count} together`}
                                                    </p>
                                                </div>
                                                {step.learning && (
                                                    <span className="rounded-sm border border-dashed px-1.5 py-0.5 text-xs whitespace-nowrap text-muted-foreground">
                                                        New
                                                    </span>
                                                )}
                                            </li>
                                        ))}
                                    </ol>
                                </div>
                            ),
                        )}
                    </div>

                    <div className="mt-5 flex flex-wrap items-center gap-x-4 gap-y-2">
                        {first ? (
                            <Button size="lg" asChild>
                                <Link href={stepHref(first)}>
                                    {first.learning ? <BookOpen /> : <Mic />}
                                    Start today’s practice
                                </Link>
                            </Button>
                        ) : (
                            <Button size="lg" disabled>
                                <Mic />
                                Start today’s practice
                            </Button>
                        )}
                        <span className="text-sm text-muted-foreground">
                            Out loud, one after another. You’ll see your marks
                            after each.
                        </span>
                    </div>

                    {moreReviews > 0 && (
                        <p className="mt-4 text-sm text-muted-foreground">
                            {moreReviews} more{' '}
                            {moreReviews === 1
                                ? 'review waits'
                                : 'reviews wait'}{' '}
                            for tomorrow: the ones you’re likeliest to still
                            remember.
                        </p>
                    )}
                </article>
            </div>

            <p className="text-sm text-muted-foreground">
                {newPerDay === 0
                    ? 'No new verses are suggested each day.'
                    : `${newPerDay} new ${newPerDay === 1 ? 'verse or card' : 'verses or cards'} a day`}
                {moreNew > 0 && ` · ${moreNew} more waiting in your library`}.{' '}
                <Link
                    href={practiceSettings()}
                    className="underline underline-offset-4"
                >
                    Change in settings
                </Link>
            </p>
        </section>
    );
}

function DoneForToday({
    stats,
    nextNew,
}: {
    stats: Stats;
    nextNew: Run | null;
}) {
    return (
        <section className="rounded-lg border bg-card p-8 text-center">
            <p className="font-display text-3xl text-pretty">
                {stats.today > 0 ? 'Done for today.' : 'Nothing is due today.'}
            </p>
            <p className="mt-2 text-muted-foreground">
                {stats.today > 0
                    ? `You recited ${stats.today} ${stats.today === 1 ? 'time' : 'times'} today${stats.today_average === null ? '' : `, averaging ${stats.today_average}%`}. Everything due is done.`
                    : 'Anything you practice from your library still counts.'}
            </p>
            <div className="mt-5 flex flex-wrap justify-center gap-3">
                {nextNew && (
                    <Button asChild>
                        <Link href={learn({ query: nextNew.query })}>
                            <BookOpen />
                            Learn one more: {nextNew.title}
                        </Link>
                    </Button>
                )}
                <Button asChild variant={nextNew ? 'outline' : 'default'}>
                    <Link href={library()}>
                        <BookOpen />
                        Practice from your library
                    </Link>
                </Button>
                <Button asChild variant={nextNew ? 'ghost' : 'outline'}>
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
                <span className="block font-semibold">{title}</span>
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

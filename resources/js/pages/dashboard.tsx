import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { index as library } from '@/routes/library';
import { create as recite } from '@/routes/recitations';

type DueItem = {
    key: string;
    title: string;
    detail: string;
    query: { units: number[] } | { passage: number };
};

export default function Dashboard({
    date,
    items,
    has_library,
    exhausted,
}: {
    date: string;
    items: DueItem[];
    has_library: boolean;
    exhausted: boolean;
}) {
    return (
        <>
            <Head title="Today" />

            <div className="w-full space-y-6 p-4 sm:p-6">
                <div>
                    <h1 className="font-display text-4xl">Today</h1>
                    <p className="mt-1 font-reference text-sm text-muted-foreground">
                        {date}
                    </p>
                </div>

                {exhausted && items.length > 0 && (
                    <p role="status" className="text-destructive-foreground">
                        You’ve used today’s transcription allowance. Recitation
                        can start again after it resets at 4:00 AM.
                    </p>
                )}

                {items.length > 0 ? (
                    <section>
                        <h2 className="mb-2 font-semibold">
                            {items.length} due
                        </h2>
                        <ul className="divide-y rounded-lg border bg-card">
                            {items.map((item) => (
                                <li
                                    key={item.key}
                                    className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3"
                                >
                                    <div className="min-w-0">
                                        <p className="font-semibold">
                                            {item.title}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {item.detail}
                                        </p>
                                    </div>
                                    {exhausted ? (
                                        <Button disabled>Recite</Button>
                                    ) : (
                                        <Button asChild>
                                            <Link
                                                href={recite({
                                                    query: {
                                                        ...item.query,
                                                        start: 1,
                                                    },
                                                })}
                                            >
                                                Recite
                                            </Link>
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                ) : (
                    <div className="rounded-lg border border-dashed p-8 text-center">
                        <p className="font-display text-2xl">
                            {has_library
                                ? 'Nothing is due today.'
                                : 'Start with one verse.'}
                        </p>
                        <p className="mt-2 text-muted-foreground">
                            {has_library
                                ? 'You can still practice anything in your library, and it counts.'
                                : 'Add something to your library, then recite it for the first time to start its schedule.'}
                        </p>
                        <Button asChild variant="outline" className="mt-4">
                            <Link href={library()}>
                                {has_library
                                    ? 'Practice from your library'
                                    : 'Go to your library'}
                            </Link>
                        </Button>
                    </div>
                )}
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Today', href: dashboard() }],
};

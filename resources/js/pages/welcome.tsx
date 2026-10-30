import { Head, Link, usePage } from '@inertiajs/react';
import { CalendarClock, Mic, SpellCheck } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import { dashboard, login, register } from '@/routes';

const steps = [
    {
        icon: Mic,
        title: 'Recite aloud',
        body: 'See the reference, then say the passage from memory.',
    },
    {
        icon: SpellCheck,
        title: 'Get graded',
        body: 'Every word is checked against the text, at the strictness you choose.',
    },
    {
        icon: CalendarClock,
        title: 'Review on time',
        body: 'Spaced repetition brings each verse back right before you forget it.',
    },
];

export default function Welcome() {
    const { auth, name } = usePage().props;

    return (
        <>
            <Head title="Welcome" />
            <div className="flex min-h-screen flex-col bg-background text-foreground">
                <header className="mx-auto flex w-full max-w-5xl items-center justify-between px-6 py-5">
                    <div className="flex items-center gap-2 font-semibold">
                        <AppLogoIcon className="size-6" />
                        {name}
                    </div>
                    <nav className="flex items-center gap-2">
                        {auth.user ? (
                            <Button asChild variant="outline" size="sm">
                                <Link href={dashboard()}>Dashboard</Link>
                            </Button>
                        ) : (
                            <>
                                <Button asChild variant="ghost" size="sm">
                                    <Link href={login()}>Log in</Link>
                                </Button>
                                <Button asChild size="sm">
                                    <Link href={register()}>Get started</Link>
                                </Button>
                            </>
                        )}
                    </nav>
                </header>

                <main className="mx-auto flex w-full max-w-5xl flex-1 flex-col justify-center gap-16 px-6 py-12">
                    <section className="grid items-center gap-12 lg:grid-cols-2">
                        <div className="space-y-6">
                            <h1 className="text-4xl font-semibold tracking-tight text-balance sm:text-5xl">
                                Hide the Word in your heart.
                            </h1>
                            <p className="max-w-md text-lg text-muted-foreground">
                                Memorize Scripture, catechisms, and creeds by
                                reciting them out loud. {name} listens, grades
                                every word, and tells you when to review.
                            </p>
                            <div className="flex gap-3">
                                {auth.user ? (
                                    <Button asChild size="lg">
                                        <Link href={dashboard()}>
                                            Go to dashboard
                                        </Link>
                                    </Button>
                                ) : (
                                    <>
                                        <Button asChild size="lg">
                                            <Link href={register()}>
                                                Get started
                                            </Link>
                                        </Button>
                                        <Button
                                            asChild
                                            size="lg"
                                            variant="outline"
                                        >
                                            <Link href={login()}>Log in</Link>
                                        </Button>
                                    </>
                                )}
                            </div>
                        </div>

                        <SampleRecitation />
                    </section>

                    <section className="grid gap-8 border-t pt-12 sm:grid-cols-3">
                        {steps.map(({ icon: Icon, title, body }) => (
                            <div key={title} className="space-y-2">
                                <Icon className="size-5 text-muted-foreground" />
                                <h2 className="font-medium">{title}</h2>
                                <p className="text-sm text-muted-foreground">
                                    {body}
                                </p>
                            </div>
                        ))}
                    </section>
                </main>

                <footer className="mx-auto w-full max-w-5xl px-6 py-6 text-xs text-muted-foreground">
                    Recordings are transcribed and discarded, never stored.
                </footer>
            </div>
        </>
    );
}

// Mirrors the live feedback during a recitation: correct words plain,
// wrong words in red as spoken, skipped words as a gap.
function SampleRecitation() {
    return (
        <div className="rounded-xl border bg-card p-6 shadow-xs">
            <div className="flex items-center justify-between text-sm">
                <span className="font-medium">Psalm 119:11</span>
                <span className="flex items-center gap-1.5 text-muted-foreground">
                    <span className="size-2 animate-pulse rounded-full bg-red-500" />
                    Listening
                </span>
            </div>
            <p className="mt-5 font-serif text-xl leading-relaxed">
                Thy word have I hid in{' '}
                <span className="text-red-600 dark:text-red-400">my</span>{' '}
                heart, that I might{' '}
                <span
                    aria-label="skipped word"
                    className="inline-block w-8 border-b-2 border-muted-foreground/40 align-baseline"
                />{' '}
                sin against thee.
            </p>
            <div className="mt-5 flex gap-4 text-xs text-muted-foreground">
                <span>
                    <span className="text-red-600 dark:text-red-400">red</span>{' '}
                    = said differently
                </span>
                <span>___ = skipped</span>
            </div>
        </div>
    );
}

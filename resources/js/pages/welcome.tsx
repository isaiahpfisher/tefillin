import { Head, Link, usePage } from '@inertiajs/react';
import { DividerCard } from '@/components/divider-card';
import { GradeBadge } from '@/components/grade-badge';
import {
    IndexCard,
    WordAllowed,
    WordChanged,
    WordMissed,
} from '@/components/index-card';
import { Button } from '@/components/ui/button';
import { copyright, dashboard, login, privacy, register } from '@/routes';

const steps = [
    {
        title: 'Say it from memory',
        body: "You see only the reference or question. Your words can appear as you speak, and if you're stuck, you can ask for one word at a time. The rest stays hidden until you've finished.",
    },
    {
        title: 'Get marked like a teacher would',
        body: 'Every word is checked against the text, or, if you choose, just the meaning. Missed and changed words are marked in red pencil, each with a short note, and you can read everything that was heard.',
    },
    {
        title: 'Get it back on time',
        body: "Spaced repetition sets the next review from how well you did. There's nothing to plan.",
    },
];

const dividers = [
    {
        tab: 'Scripture',
        sample: 'Rom 8:28–39; Ps 23; John 1:1–14',
        body: "Type a reference or browse by book, and it's split into verses for you. The King James Version is built in.",
        withEsv:
            "Type a reference or browse by book, and it's split into verses for you. Choose the King James Version or the ESV.",
    },
    {
        tab: 'Catechism',
        sample: 'What is the chief end of man?',
        body: 'Add the Westminster Shorter Catechism in one click. You get one question at a time, and each answer is graded on its own.',
    },
    {
        tab: 'Creeds',
        sample: 'The Nicene Creed',
        body: 'The Apostles’, Nicene, and Athanasian Creeds and the Chalcedonian Definition are ready to add. Recite one part or the whole thing.',
    },
    {
        tab: 'Your own',
        sample: 'Paste text or upload a file',
        body: 'Tefillin proposes where to split it. You can merge and edit before saving.',
    },
];

// Marked as the results screen would, with the score each would get.
const examples = [
    {
        name: 'Word for word',
        reference: 'John 3:16 · KJV',
        sample: (
            <>
                that{' '}
                <WordChanged said="whoever believes">
                    whosoever believeth
                </WordChanged>{' '}
                in him
            </>
        ),
        score: '92%',
        scoreClass: 'text-grade-easy',
        body: 'Every word counts, even “believes” for “believeth.” A restart doesn’t, and neither does a word the transcriber spelled wrong but you said right.',
    },
    {
        name: 'Or just the meaning',
        reference: 'Psalm 23:1 · KJV',
        sample: (
            <>
                I shall not{' '}
                <WordAllowed said="lack" reworded>
                    want
                </WordAllowed>
                .
            </>
        ),
        score: '100%',
        scoreClass: 'text-grade-easy',
        body: 'Choose to be graded on meaning, and your own words are fine as long as nothing is lost or changed.',
    },
    {
        name: 'A slip that changes it',
        reference: 'John 3:16 · KJV',
        sample: (
            <>
                should <WordMissed>not</WordMissed> perish
            </>
        ),
        score: '45%',
        scoreClass: 'text-word-wrong',
        body: 'Graded on meaning, leaving out “not” reverses the promise. That costs far more than its one word, and it’s back tomorrow.',
    },
];

export default function Welcome() {
    const { auth, name, esvEnabled } = usePage().props;

    return (
        <>
            <Head title="Memorize Scripture out loud" />
            <div className="min-h-screen overflow-clip bg-background text-foreground">
                <div className="mx-auto max-w-6xl px-5">
                    <header className="flex items-center justify-between gap-3 border-b-2 border-word-wrong py-5">
                        <span className="font-display text-2xl leading-none">
                            {name}
                        </span>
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
                                        <Link href={register()}>
                                            Get started
                                        </Link>
                                    </Button>
                                </>
                            )}
                        </nav>
                    </header>

                    <section className="grid items-center gap-10 py-10 sm:py-16 lg:grid-cols-[5fr_6fr] lg:gap-16 lg:py-20">
                        <div>
                            <h1 className="font-display text-5xl leading-[1.04] text-pretty sm:text-6xl lg:text-7xl">
                                Hide the Word in your heart.
                            </h1>
                            <p className="mt-5 mb-7 max-w-xl text-lg text-muted-foreground">
                                Memorize Scripture, catechisms, and creeds by
                                saying them out loud. {name} listens, marks
                                every word, and brings each card back right
                                before you'd forget it.
                            </p>
                            <div className="flex flex-wrap gap-2.5">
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
                                                Start your first card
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

                        <SampleCard />
                    </section>
                </div>

                <Band title="Three steps, every time.">
                    <div className="grid gap-7 md:grid-cols-3">
                        {steps.map(({ title, body }, index) => (
                            <div key={title}>
                                <span className="font-pencil text-2xl leading-none text-word-wrong">
                                    {index + 1}.
                                </span>
                                <h3 className="mt-2 mb-1.5 font-semibold">
                                    {title}
                                </h3>
                                <p className="text-muted-foreground">{body}</p>
                            </div>
                        ))}
                    </div>
                </Band>

                <Band title="Keep everything you're learning in one box.">
                    <div className="grid gap-x-3 gap-y-10 pt-7 sm:grid-cols-2 lg:grid-cols-4">
                        {dividers.map(({ tab, sample, body, withEsv }) => (
                            <DividerCard key={tab} tab={tab}>
                                <p className="font-scripture text-lg leading-snug">
                                    {sample}
                                </p>
                                <p className="mt-2.5 text-sm text-muted-foreground">
                                    {esvEnabled && withEsv ? withEsv : body}
                                </p>
                            </DividerCard>
                        ))}
                    </div>
                </Band>

                <Band title="Graded on what you remembered, not on how it was typed.">
                    <div className="grid gap-4 md:grid-cols-3">
                        {examples.map(
                            ({
                                name: level,
                                reference,
                                sample,
                                score,
                                scoreClass,
                                body,
                            }) => (
                                <div
                                    key={level}
                                    className="grid content-start gap-2.5 rounded-lg border bg-card p-5"
                                >
                                    <h3 className="flex items-baseline justify-between gap-3 font-semibold">
                                        {level}
                                        <span
                                            className={`font-pencil text-xl leading-none font-normal ${scoreClass}`}
                                        >
                                            {score}
                                        </span>
                                    </h3>
                                    <p className="font-reference text-sm text-muted-foreground">
                                        {reference}
                                    </p>
                                    <p className="font-scripture text-xl/[3.25rem]">
                                        {sample}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        {body}
                                    </p>
                                </div>
                            ),
                        )}
                    </div>
                </Band>

                <div className="border-t py-12 sm:py-16">
                    <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-5">
                        <h2 className="font-display text-3xl sm:text-4xl">
                            Start with one verse.
                        </h2>
                        <Button asChild size="lg">
                            <Link href={auth.user ? dashboard() : register()}>
                                {auth.user
                                    ? 'Go to dashboard'
                                    : 'Create an account'}
                            </Link>
                        </Button>
                    </div>
                </div>

                <footer className="mx-auto max-w-6xl px-5 pb-6 text-sm text-muted-foreground">
                    Your voice is sent to a transcription service to be turned
                    into text. If you choose to be graded on meaning, that text
                    goes to Claude, by Anthropic. {name} doesn’t keep the
                    recording.{' '}
                    <Link
                        href={privacy()}
                        className="underline underline-offset-4 hover:text-foreground"
                    >
                        How your recordings are handled
                    </Link>
                    {' · '}
                    <Link
                        href={copyright()}
                        className="underline underline-offset-4 hover:text-foreground"
                    >
                        Copyright
                    </Link>
                </footer>
            </div>
        </>
    );
}

function Band({
    title,
    children,
}: {
    title: string;
    children: React.ReactNode;
}) {
    return (
        <section className="border-t py-12 first-of-type:border-t-0 sm:py-16">
            <div className="mx-auto max-w-6xl px-5">
                <h2 className="mb-7 max-w-2xl font-display text-3xl leading-tight text-pretty sm:text-4xl">
                    {title}
                </h2>
                {children}
            </div>
        </section>
    );
}

// Mirrors the results screen: the text as written, marked up in red pencil.
function SampleCard() {
    return (
        <div
            role="img"
            aria-label="A graded card for Psalm 119:11. The word mine was said as my, and the word not was skipped. Scored 72 percent."
            className="relative px-3.5 py-6"
        >
            <div className="absolute inset-x-3.5 inset-y-2 -rotate-3 rounded-lg border bg-card px-4 py-3 font-reference text-sm text-muted-foreground shadow-sm">
                Romans 8:28
            </div>
            <div className="absolute inset-x-3.5 inset-y-2 rotate-2 rounded-lg border bg-card px-4 py-3 text-right font-reference text-sm text-muted-foreground shadow-sm">
                Shorter Catechism, Q. 1
            </div>
            <IndexCard
                reference="Psalm 119:11 · KJV"
                score="72%"
                marked
                className="relative -rotate-[0.5deg]"
                footer={
                    <>
                        <GradeBadge grade="again" />
                        <span>back tomorrow</span>
                    </>
                }
            >
                Thy word have I hid in <WordChanged said="my">mine</WordChanged>{' '}
                heart, that I might <WordMissed>not</WordMissed> sin against
                thee.
            </IndexCard>
        </div>
    );
}

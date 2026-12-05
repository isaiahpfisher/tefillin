import { Head, Link, usePage } from '@inertiajs/react';
import { home } from '@/routes';

const sections = [
    {
        title: 'When you recite',
        body: [
            'Your browser records you only between pressing Start and ending the recitation. The recording is sent through Tefillin’s server to an outside transcription service, which turns it into text.',
            'With live feedback on, your browser also sends your voice straight to that service while you recite. You can turn live feedback off in your practice settings.',
        ],
    },
    {
        title: 'How it’s graded',
        body: [
            'Word for word, the default, is graded by Tefillin itself, word by word. Nothing is sent anywhere else.',
            'If you choose to be graded on meaning, the text that was heard and the text you’re learning are sent to Claude, an AI model made by Anthropic. It compares them, scores the recitation, and writes the notes you see. Your recording isn’t sent, only the text.',
            'Anthropic handles that text under its own policy for its API.',
        ],
    },
    {
        title: 'Finding verses',
        body: [
            'If you type what you’re looking for instead of a reference, such as “verses about the armor of God”, those words are sent to Claude, which suggests passages. Nothing else about you is sent with them.',
        ],
    },
    {
        title: 'What happens to recordings',
        body: [
            'Tefillin doesn’t keep your recordings. They’re used to get the text, then dropped.',
            'The transcription service handles its copy under its own policy. It may keep the recording, and Tefillin may not be able to delete it.',
        ],
    },
    {
        title: 'What Tefillin keeps',
        body: [
            'Your name, email address, time zone, and settings; your library and review schedule; and for each recitation, the text that was heard, the notes on how it compared, and your score.',
            'You can delete items and their history from your library. Deleting your account in your profile settings deletes all of this.',
        ],
    },
];

export default function Privacy() {
    const { name } = usePage().props;

    return (
        <>
            <Head title="Privacy" />

            <div className="mx-auto min-h-screen max-w-2xl px-5 pb-16">
                <header className="border-b-2 border-word-wrong py-5">
                    <Link
                        href={home()}
                        className="font-display text-2xl leading-none"
                    >
                        {name}
                    </Link>
                </header>

                <main>
                    <h1 className="mt-10 font-display text-4xl text-pretty">
                        Your voice and your data
                    </h1>
                    {sections.map(({ title, body }) => (
                        <section key={title} className="mt-8 space-y-3">
                            <h2 className="font-display text-2xl">{title}</h2>
                            {body.map((paragraph) => (
                                <p key={paragraph}>{paragraph}</p>
                            ))}
                        </section>
                    ))}
                </main>
            </div>
        </>
    );
}

import { Head, Link, usePage } from '@inertiajs/react';
import { home, privacy } from '@/routes';

// Crossway asks for this notice on a copyright page (§4.3).
export default function Copyright() {
    const { name } = usePage().props;

    return (
        <>
            <Head title="Copyright" />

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
                        Copyright
                    </h1>

                    <section className="mt-8 space-y-3">
                        <h2 className="font-display text-2xl">
                            English Standard Version
                        </h2>
                        <p>
                            Scripture quotations marked “ESV” are from the ESV®
                            Bible (The Holy Bible, English Standard Version®), ©
                            2001 by Crossway, a publishing ministry of Good News
                            Publishers. Used by permission. All rights reserved.
                            The ESV text may not be quoted in any publication
                            made available to the public by a Creative Commons
                            license. The ESV may not be translated into any
                            other language.
                        </p>
                        <p>
                            Users may not copy or download more than 500 verses
                            of the ESV Bible or more than one half of any book
                            of the ESV Bible.
                        </p>
                        <p>
                            ESV text is provided by the{' '}
                            <a
                                href="https://www.esv.org"
                                className="underline underline-offset-4"
                            >
                                ESV API at www.esv.org
                            </a>
                            . {name} is free and non-commercial.
                        </p>
                    </section>

                    <section className="mt-8 space-y-3">
                        <h2 className="font-display text-2xl">
                            King James Version
                        </h2>
                        <p>
                            The King James Version is in the public domain in
                            the United States.
                        </p>
                    </section>

                    <section className="mt-8 space-y-3">
                        <h2 className="font-display text-2xl">
                            Creeds and catechisms
                        </h2>
                        <p>
                            The creeds and the Westminster Shorter Catechism
                            offered in {name} are in the public domain.
                        </p>
                    </section>

                    <p className="mt-10 text-sm text-muted-foreground">
                        <Link
                            href={privacy()}
                            className="underline underline-offset-4 hover:text-foreground"
                        >
                            How your recordings are handled
                        </Link>
                    </p>
                </main>
            </div>
        </>
    );
}

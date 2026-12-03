import { Head, Link } from '@inertiajs/react';
import { BookOpen, ChevronRight, Plus } from 'lucide-react';
import { DividerCard } from '@/components/divider-card';
import Heading from '@/components/heading';
import { DueBadge, MemoryBar, progressText } from '@/components/memory-bar';
import type { Progress } from '@/components/memory-bar';
import { Button } from '@/components/ui/button';
import { show as showDocument } from '@/routes/documents';
import { add, chapter as chapterRoute } from '@/routes/library';

type Chapter = Progress & { chapter: number; label: string; total: number };

type Translation = {
    code: string;
    name: string;
    books: { number: number; label: string; chapters: Chapter[] }[];
};

type Text = Progress & { id: number; title: string; sections: number };

export default function Library({
    bible,
    texts,
}: {
    bible: Translation[];
    texts: Text[];
}) {
    const empty = bible.length === 0 && texts.length === 0;

    return (
        <>
            <Head title="Library" />

            <div className="w-full space-y-6 p-4 sm:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Library"
                        description="Everything you’re learning. Open a chapter or text to recite it, all at once or a piece at a time."
                    />
                    <Button asChild>
                        <Link href={add()}>
                            <Plus />
                            Add
                        </Link>
                    </Button>
                </div>

                {empty && (
                    <div className="rounded-lg border border-dashed p-8 text-center">
                        <BookOpen className="mx-auto size-8 text-muted-foreground" />
                        <p className="mt-3 font-display text-2xl">
                            Nothing here yet.
                        </p>
                        <p className="mt-2 text-muted-foreground">
                            Add a verse, a chapter, a creed, or your own text.
                        </p>
                        <Button asChild className="mt-4">
                            <Link href={add()}>Add your first passage</Link>
                        </Button>
                    </div>
                )}

                {bible.map((translation) => (
                    <section key={translation.code} className="pt-7">
                        <h2 className="sr-only">
                            The Bible, {translation.name}
                        </h2>
                        <DividerCard
                            tab={translation.code}
                            className="space-y-6 p-5"
                        >
                            {translation.books.map((book) => (
                                <div key={book.number}>
                                    <h3 className="font-semibold">
                                        {book.label}
                                    </h3>
                                    <ul className="mt-2 grid gap-2 sm:grid-cols-2">
                                        {book.chapters.map((chapter) => (
                                            <li key={chapter.chapter}>
                                                <ChapterTile
                                                    chapter={chapter}
                                                    href={
                                                        chapterRoute({
                                                            translation:
                                                                translation.code,
                                                            bookNumber:
                                                                book.number,
                                                            chapter:
                                                                chapter.chapter,
                                                        }).url
                                                    }
                                                />
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            ))}
                        </DividerCard>
                    </section>
                ))}

                {texts.length > 0 && (
                    <section className="pt-7">
                        <h2 className="sr-only">Texts</h2>
                        <DividerCard tab="Texts" className="p-2">
                            <ul className="divide-y">
                                {texts.map((text) => (
                                    <li key={text.id}>
                                        <Link
                                            href={showDocument(text.id)}
                                            className="group flex items-center gap-4 rounded-md px-3 py-3 hover:bg-accent"
                                        >
                                            <div className="min-w-0 flex-1 space-y-1.5">
                                                <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                                    <span className="font-semibold">
                                                        {text.title}
                                                    </span>
                                                    <DueBadge due={text.due} />
                                                </div>
                                                <MemoryBar progress={text} />
                                                <p className="text-sm text-muted-foreground">
                                                    {text.items}{' '}
                                                    {text.items === 1
                                                        ? 'card'
                                                        : 'cards'}
                                                    {text.sections > 1 &&
                                                        ` in ${text.sections} sections`}
                                                    {progressText(text) &&
                                                        ` · ${progressText(text)}`}
                                                </p>
                                            </div>
                                            <ChevronRight className="size-5 shrink-0 text-muted-foreground group-hover:text-foreground" />
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </DividerCard>
                    </section>
                )}
            </div>
        </>
    );
}

function ChapterTile({ chapter, href }: { chapter: Chapter; href: string }) {
    const whole = chapter.items === chapter.total;

    return (
        <Link
            href={href}
            className="group flex h-full items-center gap-3 rounded-md border bg-background px-3 py-2.5 hover:bg-accent"
        >
            <div className="min-w-0 flex-1 space-y-1.5">
                <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <span className="font-reference">{chapter.label}</span>
                    <DueBadge due={chapter.due} />
                </div>
                <MemoryBar progress={chapter} />
                <p className="text-xs text-muted-foreground">
                    {whole
                        ? `All ${chapter.total} verses`
                        : chapter.items === 1
                          ? '1 verse'
                          : `${chapter.items} verses`}
                    {progressText(chapter) && ` · ${progressText(chapter)}`}
                </p>
            </div>
            <ChevronRight className="size-4 shrink-0 text-muted-foreground group-hover:text-foreground" />
        </Link>
    );
}

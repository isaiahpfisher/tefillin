import { Head, Link } from '@inertiajs/react';
import { BookOpen, Plus } from 'lucide-react';
import Heading from '@/components/heading';
import { LibraryRow } from '@/components/library-row';
import type { LibraryItem } from '@/components/library-row';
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

const plural = (count: number, noun: string) =>
    `${count} ${noun}${count === 1 ? '' : 's'}`;

// Chapters and texts alike, the Bible first in its own order, then texts by
// title.
function libraryItems(bible: Translation[], texts: Text[]): LibraryItem[] {
    const chapters = bible.flatMap((translation) =>
        translation.books.flatMap((book) =>
            book.chapters.map((chapter) => ({
                ...chapter,
                key: `${translation.code}-${book.number}-${chapter.chapter}`,
                href: chapterRoute({
                    translation: translation.code,
                    bookNumber: book.number,
                    chapter: chapter.chapter,
                }).url,
                title: chapter.label,
                code: translation.code,
                translation: translation.name,
                size:
                    chapter.items === chapter.total
                        ? `All ${chapter.total} verses`
                        : plural(chapter.items, 'verse'),
            })),
        ),
    );

    const documents = texts.map((text) => ({
        ...text,
        key: `text-${text.id}`,
        href: showDocument(text.id).url,
        size:
            text.items === 0
                ? 'No cards yet'
                : plural(text.items, 'card') +
                  (text.sections > 1 ? ` in ${text.sections} sections` : ''),
    }));

    return [...chapters, ...documents];
}

// What a chapter or text needs: reviewing or starting, more practice, or
// nothing for now. Something not started yet needs you too, so it sits with
// what's due, after it.
function groupsOf(items: LibraryItem[]) {
    const needsYou = items
        .filter((item) => item.due > 0 || item.new > 0 || item.items === 0)
        .sort(
            (a, b) =>
                b.due - a.due ||
                Number(a.new === a.items) - Number(b.new === b.items),
        );
    const rest = items.filter((item) => !needsYou.includes(item));

    return [
        { title: 'Needs you', items: needsYou },
        {
            title: 'Practicing',
            items: rest.filter((item) => item.learning > 0),
        },
        {
            title: 'Memorized',
            items: rest.filter((item) => item.learning === 0),
        },
    ].filter((group) => group.items.length > 0);
}

export default function Library({
    bible,
    texts,
}: {
    bible: Translation[];
    texts: Text[];
}) {
    const groups = groupsOf(libraryItems(bible, texts));

    return (
        <>
            <Head title="Library" />

            <div className="w-full space-y-6 p-4 sm:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Library"
                        description="Everything you’re memorizing, with what needs you first."
                    />
                    <Button asChild>
                        <Link href={add()}>
                            <Plus />
                            Add
                        </Link>
                    </Button>
                </div>

                {groups.length === 0 && (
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

                {groups.map((group) => (
                    <section key={group.title} className="space-y-2">
                        <h2 className="font-semibold">{group.title}</h2>
                        <ul className="divide-y overflow-hidden rounded-lg border bg-card">
                            {group.items.map((item) => (
                                <li key={item.key}>
                                    <LibraryRow item={item} />
                                </li>
                            ))}
                        </ul>
                    </section>
                ))}
            </div>
        </>
    );
}

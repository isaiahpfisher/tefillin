import { Form, Head, Link, router } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useState } from 'react';
import CollectionController from '@/actions/App/Http/Controllers/CollectionController';
import LibraryController from '@/actions/App/Http/Controllers/LibraryController';
import LibraryItemController from '@/actions/App/Http/Controllers/LibraryItemController';
import { DividerCard } from '@/components/divider-card';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { DeleteItemDialog } from '@/components/item-actions';
import type { ItemType } from '@/components/item-actions';
import { strictnessLabels } from '@/components/meaning-note';
import { TranslationSelect } from '@/components/translation-select';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn, errorProps } from '@/lib/utils';
import { index as builtInTexts } from '@/routes/built-in-texts';
import { show as showCollection } from '@/routes/collections';
import {
    create as createDocument,
    show as showDocument,
} from '@/routes/documents';
import { browse, chapter as chapterRoute } from '@/routes/library';

type Translation = { id: number; code: string; name: string };

type Chapter = {
    book: number;
    chapter: number;
    label: string;
    verses: number;
    passages: number;
};

type TranslationTree = {
    code: string;
    name: string;
    books: { label: string; chapters: Chapter[] }[];
};

type Text = { id: number; title: string; built_in: boolean; items: number };

type CollectionSummary = {
    id: number;
    name: string;
    strictness: string;
    threshold: number;
    items: number;
};

type ArchivedItem = {
    type: ItemType;
    id: number;
    label: string;
    detail: string | null;
};

// Small libraries read better fully open; large ones would be a wall of links.
const OPEN_BOOKS_UP_TO = 3;

export default function Library({
    translations,
    default_translation_id,
    tree,
    collections,
    archived,
    documents,
}: {
    translations: Translation[];
    default_translation_id: number | null;
    tree: TranslationTree[];
    collections: CollectionSummary[];
    archived: ArchivedItem[];
    documents: Text[];
}) {
    const isEmpty =
        tree.length === 0 && documents.length === 0 && collections.length === 0;
    const [adding, setAdding] = useState<'scripture' | 'collection' | null>(
        isEmpty ? 'scripture' : null,
    );

    const toggle = (form: 'scripture' | 'collection') =>
        setAdding((current) => (current === form ? null : form));

    return (
        <>
            <Head title="Library" />

            <div className="w-full space-y-10 p-4 sm:p-6">
                <div className="space-y-4">
                    <div className="flex flex-wrap items-start justify-between gap-x-6 gap-y-3">
                        <Heading
                            title="Library"
                            description="Everything you’re memorizing, by translation and book."
                        />
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                aria-expanded={adding === 'scripture'}
                                onClick={() => toggle('scripture')}
                            >
                                Add scripture
                            </Button>
                            <Button asChild variant="outline">
                                <Link href={builtInTexts()}>
                                    Add catechism or creed
                                </Link>
                            </Button>
                            <Button asChild variant="outline">
                                <Link href={createDocument()}>
                                    Add custom text
                                </Link>
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                aria-expanded={adding === 'collection'}
                                onClick={() => toggle('collection')}
                            >
                                New collection
                            </Button>
                        </div>
                    </div>

                    {adding === 'scripture' && (
                        <Form
                            {...LibraryController.store.form()}
                            options={{ preserveScroll: true }}
                            resetOnSuccess={['references']}
                            className="grid gap-3 rounded-lg border bg-card p-4 sm:flex sm:flex-wrap sm:items-end"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid flex-1 gap-2">
                                        <Label htmlFor="references">
                                            Add scripture
                                        </Label>
                                        <Input
                                            id="references"
                                            {...errorProps(
                                                'references',
                                                errors.references,
                                            )}
                                            name="references"
                                            required
                                            autoComplete="off"
                                            placeholder="Rom 8:28–39; Ps 23; John 3:16"
                                        />
                                    </div>

                                    <TranslationSelect
                                        translations={translations}
                                        defaultId={default_translation_id}
                                    />

                                    <Button disabled={processing}>Add</Button>

                                    <div className="sm:w-full">
                                        <InputError
                                            id="references-error"
                                            message={errors.references}
                                        />
                                        <InputError
                                            message={errors.translation_id}
                                        />
                                        {!errors.references && (
                                            <p className="text-sm text-muted-foreground">
                                                Separate references with commas
                                                or semicolons. A range or
                                                chapter becomes a passage you
                                                can also recite as a whole.{' '}
                                                <Link
                                                    href={browse()}
                                                    className="font-medium text-foreground underline underline-offset-4"
                                                >
                                                    Browse by book instead
                                                </Link>
                                            </p>
                                        )}
                                    </div>
                                </>
                            )}
                        </Form>
                    )}

                    {adding === 'collection' && (
                        <Form
                            {...CollectionController.store.form()}
                            className="grid gap-3 rounded-lg border bg-card p-4 sm:grid-cols-[1fr_auto] sm:items-end"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="collection-name">
                                            New collection
                                        </Label>
                                        <Input
                                            id="collection-name"
                                            {...errorProps(
                                                'collection-name',
                                                errors.name,
                                            )}
                                            name="name"
                                            required
                                            maxLength={100}
                                            autoComplete="off"
                                            placeholder="Sermon on the Mount"
                                        />
                                    </div>
                                    <Button
                                        variant="outline"
                                        disabled={processing}
                                    >
                                        Create
                                    </Button>
                                    <div className="sm:col-span-2">
                                        <InputError
                                            id="collection-name-error"
                                            message={errors.name}
                                        />
                                        {!errors.name && (
                                            <p className="text-sm text-muted-foreground">
                                                Group verses, passages, and
                                                custom texts together, with
                                                their own strictness and passing
                                                score.
                                            </p>
                                        )}
                                    </div>
                                </>
                            )}
                        </Form>
                    )}
                </div>

                {isEmpty ? (
                    <div className="rounded-lg border border-dashed p-8 text-center">
                        <p className="font-display text-2xl">
                            Your library is empty.
                        </p>
                        <p className="mt-2 text-muted-foreground">
                            Add your first verse above. Psalm 23 or John 3:16
                            are good places to start. You can also add a
                            catechism or creed.
                        </p>
                    </div>
                ) : (
                    <div className="space-y-12 pt-7">
                        {collections.length > 0 && (
                            <DividerCard tab="Collections" className="p-0">
                                <h2 className="sr-only">Collections</h2>
                                <ul className="divide-y">
                                    {collections.map((collection) => (
                                        <li key={collection.id}>
                                            <Link
                                                href={showCollection(
                                                    collection.id,
                                                )}
                                                className="flex items-baseline justify-between gap-3 px-4 py-3 hover:bg-accent"
                                            >
                                                <span className="min-w-0 font-semibold">
                                                    {collection.name}
                                                </span>
                                                <span className="text-sm whitespace-nowrap text-muted-foreground">
                                                    {collection.items}{' '}
                                                    {collection.items === 1
                                                        ? 'item'
                                                        : 'items'}{' '}
                                                    ·{' '}
                                                    {strictnessLabels[
                                                        collection.strictness
                                                    ] ??
                                                        collection.strictness}{' '}
                                                    · {collection.threshold}%
                                                </span>
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            </DividerCard>
                        )}

                        {tree.map((translation) => (
                            <TranslationSection
                                key={translation.code}
                                translation={translation}
                            />
                        ))}

                        <TextsSection
                            tab="Catechisms and creeds"
                            title="Catechisms and creeds"
                            texts={documents.filter((text) => text.built_in)}
                        />
                        <TextsSection
                            tab="Custom"
                            title="Custom texts"
                            texts={documents.filter((text) => !text.built_in)}
                        />
                    </div>
                )}

                {archived.length > 0 && <ArchivedSection items={archived} />}
            </div>
        </>
    );
}

function ArchivedSection({ items }: { items: ArchivedItem[] }) {
    return (
        <Collapsible className="rounded-lg border bg-card">
            <CollapsibleTrigger className="group flex w-full items-center gap-2 px-4 py-3 text-left font-semibold hover:bg-accent">
                <ChevronRight className="size-4 text-muted-foreground transition-transform group-data-[state=open]:rotate-90" />
                Archived
                <span className="ml-auto text-sm font-normal text-muted-foreground">
                    {items.length} {items.length === 1 ? 'item' : 'items'}
                </span>
            </CollapsibleTrigger>
            <CollapsibleContent>
                <p className="px-4 pb-2 text-sm text-muted-foreground">
                    Archived items aren’t due and don’t appear in collections.
                    Their schedules and history are kept.
                </p>
                <ul className="divide-y border-t">
                    {items.map((item) => (
                        <ArchivedRow
                            key={`${item.type}-${item.id}`}
                            item={item}
                        />
                    ))}
                </ul>
            </CollapsibleContent>
        </Collapsible>
    );
}

function ArchivedRow({ item }: { item: ArchivedItem }) {
    const [confirming, setConfirming] = useState(false);

    return (
        <li className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-3">
            <span className="min-w-0 font-medium">
                {item.label}
                {item.detail && (
                    <span className="ml-2 text-sm font-normal text-muted-foreground">
                        {item.detail}
                    </span>
                )}
            </span>
            <span className="flex items-center gap-2">
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() =>
                        router.post(
                            LibraryItemController.restore.url([
                                item.type,
                                item.id,
                            ]),
                            {},
                            { preserveScroll: true },
                        )
                    }
                >
                    Restore
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    onClick={() => setConfirming(true)}
                >
                    Delete
                </Button>
            </span>
            <DeleteItemDialog
                type={item.type}
                id={item.id}
                label={item.label}
                open={confirming}
                onOpenChange={setConfirming}
            />
        </li>
    );
}

function TextsSection({
    tab,
    title,
    texts,
}: {
    tab: string;
    title: string;
    texts: Text[];
}) {
    if (texts.length === 0) {
        return null;
    }

    return (
        <DividerCard tab={tab} className="p-0">
            <h2 className="sr-only">{title}</h2>
            <ul className="divide-y">
                {texts.map((text) => (
                    <li key={text.id}>
                        <Link
                            href={showDocument(text.id)}
                            className="flex items-baseline justify-between gap-3 px-4 py-3 hover:bg-accent"
                        >
                            <span className="min-w-0 font-semibold">
                                {text.title}
                            </span>
                            <span className="text-sm whitespace-nowrap text-muted-foreground">
                                {text.items}{' '}
                                {text.items === 1 ? 'item' : 'items'}
                            </span>
                        </Link>
                    </li>
                ))}
            </ul>
        </DividerCard>
    );
}

function TranslationSection({ translation }: { translation: TranslationTree }) {
    return (
        <DividerCard tab={translation.code} className="p-0">
            <h2 className="sr-only">{translation.name}</h2>
            <div className="divide-y">
                {translation.books.map((book) => (
                    <Collapsible
                        key={book.label}
                        defaultOpen={
                            translation.books.length <= OPEN_BOOKS_UP_TO
                        }
                    >
                        <CollapsibleTrigger className="group flex w-full items-center gap-2 px-4 py-3 text-left font-semibold hover:bg-accent">
                            <ChevronRight className="size-4 text-muted-foreground transition-transform group-data-[state=open]:rotate-90" />
                            {book.label}
                            <span className="ml-auto text-sm font-normal text-muted-foreground">
                                {book.chapters.length}{' '}
                                {book.chapters.length === 1
                                    ? 'chapter'
                                    : 'chapters'}
                            </span>
                        </CollapsibleTrigger>
                        <CollapsibleContent>
                            <ul
                                className={cn(
                                    'grid gap-px px-4 pb-3',
                                    book.chapters.length > 4 &&
                                        'sm:grid-cols-2',
                                )}
                            >
                                {book.chapters.map((chapter) => (
                                    <li key={chapter.chapter}>
                                        <Link
                                            href={chapterRoute({
                                                translation: translation.code,
                                                bookNumber: chapter.book,
                                                chapter: chapter.chapter,
                                            })}
                                            className="flex items-baseline justify-between gap-3 rounded-md px-2 py-1.5 hover:bg-accent"
                                        >
                                            <span>{chapter.label}</span>
                                            <span className="text-sm whitespace-nowrap text-muted-foreground">
                                                {countLabel(chapter)}
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </CollapsibleContent>
                    </Collapsible>
                ))}
            </div>
        </DividerCard>
    );
}

function countLabel({ verses, passages }: Chapter) {
    const parts = [`${verses} ${verses === 1 ? 'verse' : 'verses'}`];

    if (passages > 0) {
        parts.push(`${passages} ${passages === 1 ? 'passage' : 'passages'}`);
    }

    return parts.join(' · ');
}

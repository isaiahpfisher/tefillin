import { Form, Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, X } from 'lucide-react';
import CollectionController from '@/actions/App/Http/Controllers/CollectionController';
import { DueLabel } from '@/components/due-label';
import { GradingFields } from '@/components/grading-fields';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    passage as passageHistory,
    unit as unitHistory,
} from '@/routes/history';
import { index as library } from '@/routes/library';
import { create as recite } from '@/routes/recitations';

type ReciteQuery = { units: number[] } | { passage: number };

type Scheduled = { due_on: string | null; is_due: boolean };

type Section = Scheduled & {
    id: number;
    label: string;
    item_count: number;
    query: ReciteQuery;
};

type Item = Scheduled & {
    type: 'unit' | 'passage' | 'document';
    id: number;
    label: string;
    detail: string | null;
    query: ReciteQuery | null;
    sections: Section[];
};

type Collection = {
    id: number;
    name: string;
    strictness: string;
    threshold: number;
};

export default function ShowCollection({
    collection,
    items,
    translations,
    default_translation_id,
    documents,
}: {
    collection: Collection;
    items: Item[];
    translations: { id: number; code: string }[];
    default_translation_id: number | null;
    documents: { id: number; title: string }[];
}) {
    return (
        <>
            <Head title={collection.name} />

            <div className="w-full space-y-8 p-4 sm:p-6">
                <div>
                    <Link
                        href={library()}
                        className="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
                    >
                        <ArrowLeft className="size-4" />
                        Library
                    </Link>
                    <h1 className="mt-3 font-display text-4xl text-balance">
                        {collection.name}
                    </h1>
                    <p className="mt-1 font-reference text-sm text-muted-foreground">
                        <span className="capitalize">
                            {collection.strictness}
                        </span>{' '}
                        · {collection.threshold}% to pass
                    </p>
                </div>

                <section>
                    <h2 className="mb-2 font-semibold">In this collection</h2>
                    {items.length === 0 ? (
                        <p className="rounded-lg border border-dashed p-6 text-center text-muted-foreground">
                            Nothing here yet. Add verses, passages, or a custom
                            text below.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border bg-card">
                            {items.map((item) => (
                                <ItemRow
                                    key={`${item.type}-${item.id}`}
                                    item={item}
                                    collection={collection}
                                />
                            ))}
                        </ul>
                    )}
                    {items.length > 0 && (
                        <p className="mt-2 text-sm text-muted-foreground">
                            Reciting from here uses this collection’s settings.
                            On your Today list, an item in several collections
                            uses the strictest of them.
                        </p>
                    )}
                </section>

                <section className="space-y-4 rounded-lg border bg-card p-4">
                    <h2 className="font-semibold">Add to this collection</h2>

                    <Form
                        {...CollectionController.addScripture.form(
                            collection.id,
                        )}
                        options={{ preserveScroll: true }}
                        resetOnSuccess={['references']}
                        className="grid gap-3 sm:grid-cols-[1fr_auto_auto] sm:items-end"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="references">
                                        Scripture
                                    </Label>
                                    <Input
                                        id="references"
                                        name="references"
                                        required
                                        autoComplete="off"
                                        placeholder="Matt 5:1–12; Ps 23; John 3:16"
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="translation_id">
                                        Translation
                                    </Label>
                                    <Select
                                        name="translation_id"
                                        defaultValue={String(
                                            default_translation_id,
                                        )}
                                    >
                                        <SelectTrigger
                                            id="translation_id"
                                            className="w-full sm:w-28"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {translations.map((translation) => (
                                                <SelectItem
                                                    key={translation.id}
                                                    value={String(
                                                        translation.id,
                                                    )}
                                                >
                                                    {translation.code}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                                <Button disabled={processing}>Add</Button>
                                <div className="sm:col-span-3">
                                    <InputError message={errors.references} />
                                    <p className="text-sm text-muted-foreground">
                                        Anything not in your library yet is
                                        added there too.
                                    </p>
                                </div>
                            </>
                        )}
                    </Form>

                    {documents.length > 0 && (
                        <Form
                            {...CollectionController.addDocument.form(
                                collection.id,
                            )}
                            options={{ preserveScroll: true }}
                            className="grid gap-3 border-t pt-4 sm:grid-cols-[1fr_auto] sm:items-end"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="document_id">
                                            Custom text
                                        </Label>
                                        <Select name="document_id">
                                            <SelectTrigger
                                                id="document_id"
                                                className="w-full"
                                            >
                                                <SelectValue placeholder="Choose a custom text" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {documents.map((document) => (
                                                    <SelectItem
                                                        key={document.id}
                                                        value={String(
                                                            document.id,
                                                        )}
                                                    >
                                                        {document.title}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <Button disabled={processing}>Add</Button>
                                    <div className="sm:col-span-2">
                                        <InputError
                                            message={errors.document_id}
                                        />
                                    </div>
                                </>
                            )}
                        </Form>
                    )}
                </section>

                <section className="rounded-lg border bg-card p-4">
                    <h2 className="mb-4 font-semibold">Settings</h2>
                    <Form
                        {...CollectionController.update.form(collection.id)}
                        options={{ preserveScroll: true }}
                        className="space-y-6"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="name">Name</Label>
                                    <Input
                                        id="name"
                                        name="name"
                                        required
                                        maxLength={100}
                                        defaultValue={collection.name}
                                    />
                                    <InputError message={errors.name} />
                                </div>

                                <GradingFields
                                    strictness={collection.strictness}
                                    threshold={collection.threshold}
                                    errors={errors}
                                />

                                <Button disabled={processing}>Save</Button>
                            </>
                        )}
                    </Form>
                </section>

                <DeleteCollection collection={collection} />
            </div>
        </>
    );
}

function ItemRow({ item, collection }: { item: Item; collection: Collection }) {
    return (
        <li className="px-4 py-3">
            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                <span className="min-w-0 font-medium">
                    {item.label}
                    {item.detail && (
                        <span className="ml-2 text-sm font-normal text-muted-foreground">
                            {item.detail}
                        </span>
                    )}
                </span>
                <span className="flex items-center gap-3">
                    {item.query && (
                        <ReciteActions
                            type={item.type}
                            id={item.id}
                            schedule={item}
                            query={item.query}
                            collection={collection}
                        />
                    )}
                    <button
                        type="button"
                        aria-label={`Remove ${item.label} from this collection`}
                        onClick={() =>
                            router.delete(
                                CollectionController.removeItem.url([
                                    collection.id,
                                    item.type,
                                    item.id,
                                ]),
                                { preserveScroll: true },
                            )
                        }
                        className="rounded-sm p-1 text-muted-foreground hover:bg-accent hover:text-accent-foreground"
                    >
                        <X className="size-4" />
                    </button>
                </span>
            </div>

            {item.sections.length > 0 && (
                <ul className="mt-2 space-y-2 border-l-2 pl-3">
                    {item.sections.map((section) => (
                        <li
                            key={section.id}
                            className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1"
                        >
                            <span className="text-sm">
                                {section.label}
                                <span className="ml-2 text-muted-foreground">
                                    {section.item_count}{' '}
                                    {section.item_count === 1
                                        ? 'item'
                                        : 'items'}
                                </span>
                            </span>
                            <span className="flex items-center gap-3">
                                <ReciteActions
                                    schedule={section}
                                    query={section.query}
                                    collection={collection}
                                />
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </li>
    );
}

function ReciteActions({
    type,
    id,
    schedule,
    query,
    collection,
}: {
    type?: Item['type'];
    id?: number;
    schedule: Scheduled;
    query: ReciteQuery;
    collection: Collection;
}) {
    return (
        <>
            <DueLabel dueOn={schedule.due_on} isDue={schedule.is_due} />
            {schedule.due_on && id !== undefined && type !== 'document' && (
                <Link
                    href={
                        type === 'passage'
                            ? passageHistory(id)
                            : unitHistory(id)
                    }
                    className="text-sm text-muted-foreground underline underline-offset-4 hover:text-foreground"
                >
                    History
                </Link>
            )}
            <Button asChild size="sm" variant="outline">
                <Link
                    href={recite({
                        query: { ...query, collection: collection.id },
                    })}
                >
                    Recite
                </Link>
            </Button>
        </>
    );
}

function DeleteCollection({ collection }: { collection: Collection }) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button variant="outline">Delete collection</Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>Delete “{collection.name}”?</DialogTitle>
                <DialogDescription>
                    Its verses, passages, and custom texts stay in your library
                    with their schedules. Only the group and its settings go
                    away.
                </DialogDescription>
                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <Button variant="secondary">Cancel</Button>
                    </DialogClose>
                    <Button
                        variant="destructive"
                        onClick={() =>
                            router.delete(
                                CollectionController.destroy.url(collection.id),
                            )
                        }
                    >
                        Delete collection
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

ShowCollection.layout = {
    breadcrumbs: [{ title: 'Library', href: library() }],
};

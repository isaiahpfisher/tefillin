import { Form, Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, BookOpen, FileText, ScrollText } from 'lucide-react';
import { useState } from 'react';
import LibraryController from '@/actions/App/Http/Controllers/LibraryController';
import { BiblePicker } from '@/components/bible-picker';
import type { Book, Translation } from '@/components/bible-picker';
import InputError from '@/components/input-error';
import { TranslationSelect } from '@/components/translation-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { cn, errorProps } from '@/lib/utils';
import { create as createDocument, storeStarter } from '@/routes/documents';
import { add, index as library } from '@/routes/library';

type Tab = 'bible' | 'creeds' | 'own';

type Starter = {
    slug: string;
    title: string;
    kind: string;
    description: string;
    cards: number;
};

const tabs: { id: Tab; label: string; icon: typeof BookOpen }[] = [
    { id: 'bible', label: 'Bible', icon: BookOpen },
    { id: 'creeds', label: 'Creeds & catechisms', icon: ScrollText },
    { id: 'own', label: 'Your own text', icon: FileText },
];

const examples = [
    'Psalm 23',
    'John 3:16–18',
    'Romans 8:28–39',
    'Philippians 4:4–8',
];

export default function AddToLibrary({
    tab,
    references,
    translations,
    default_translation_id,
    books,
    starters,
}: {
    tab: Tab;
    references: string;
    translations: Translation[];
    default_translation_id: number | null;
    books: Book[];
    starters: Starter[];
}) {
    return (
        <>
            <Head title="Add to your library" />

            <div className="w-full space-y-8 p-4 sm:p-6">
                <div>
                    <Link
                        href={library()}
                        className="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
                    >
                        <ArrowLeft className="size-4" />
                        Library
                    </Link>
                    <h1 className="mt-3 font-display text-4xl">
                        Add to your library
                    </h1>
                </div>

                <nav
                    aria-label="What to add"
                    className="flex flex-wrap gap-1 border-b"
                >
                    {tabs.map(({ id, label, icon: Icon }) => (
                        <Link
                            key={id}
                            href={add({
                                query: id === 'bible' ? {} : { tab: id },
                            })}
                            preserveState
                            replace
                            aria-current={tab === id ? 'page' : undefined}
                            className={cn(
                                '-mb-px inline-flex items-center gap-2 border-b-2 px-3 py-2 text-sm font-medium transition-colors',
                                tab === id
                                    ? 'border-word-wrong text-foreground'
                                    : 'border-transparent text-muted-foreground hover:text-foreground',
                            )}
                        >
                            <Icon className="size-4" />
                            {label}
                        </Link>
                    ))}
                </nav>

                {tab === 'bible' && (
                    <div className="space-y-10">
                        <ByReference
                            references={references}
                            translations={translations}
                            defaultId={default_translation_id}
                        />
                        <section className="space-y-3">
                            <div>
                                <h2 className="font-semibold">Or browse</h2>
                                <p className="text-sm text-muted-foreground">
                                    Pick a book, then tick chapters or verses.
                                    You can add from several books at once.
                                </p>
                            </div>
                            <BiblePicker
                                translations={translations}
                                default_translation_id={default_translation_id}
                                books={books}
                            />
                        </section>
                    </div>
                )}

                {tab === 'creeds' && <Starters starters={starters} />}

                {tab === 'own' && <OwnText />}
            </div>
        </>
    );
}

function ByReference({
    references,
    translations,
    defaultId,
}: {
    references: string;
    translations: Translation[];
    defaultId: number | null;
}) {
    const [value, setValue] = useState(references);

    return (
        <Form
            {...LibraryController.store.form()}
            className="space-y-3 rounded-lg border bg-card p-4 sm:p-5"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid gap-3 sm:flex sm:items-end">
                        <div className="grid flex-1 gap-2">
                            <Label htmlFor="references">Type a reference</Label>
                            <Input
                                id="references"
                                name="references"
                                value={value}
                                onChange={(event) =>
                                    setValue(event.target.value)
                                }
                                required
                                autoFocus
                                autoComplete="off"
                                placeholder="Psalm 23; John 3:16–18"
                                className="font-reference"
                                {...errorProps('references', errors.references)}
                            />
                        </div>
                        <TranslationSelect
                            translations={translations}
                            defaultId={defaultId}
                        />
                        <Button disabled={processing}>
                            {processing && <Spinner />}
                            Add
                        </Button>
                    </div>
                    <InputError
                        id="references-error"
                        message={errors.references}
                    />
                    <InputError message={errors.translation_id} />
                    <p className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                        Try
                        {examples.map((example) => (
                            <button
                                key={example}
                                type="button"
                                onClick={() => setValue(example)}
                                className="rounded-sm border bg-background px-2 py-0.5 font-reference text-foreground hover:bg-accent"
                            >
                                {example}
                            </button>
                        ))}
                    </p>
                </>
            )}
        </Form>
    );
}

// Public-domain creeds and catechisms, copied in as the user's own text.
function Starters({ starters }: { starters: Starter[] }) {
    const [adding, setAdding] = useState<string | null>(null);

    return (
        <section className="space-y-3">
            <p className="text-muted-foreground">
                Each becomes a text in your library that you can practice a card
                at a time, and edit if your church words it differently.
            </p>
            <ul className="grid gap-3 sm:grid-cols-2">
                {starters.map((starter) => (
                    <li key={starter.slug}>
                        <article className="flex h-full flex-col rounded-lg border bg-card p-4">
                            <p className="font-reference text-xs text-muted-foreground uppercase">
                                {starter.kind} · {starter.cards}{' '}
                                {starter.cards === 1 ? 'card' : 'cards'}
                            </p>
                            <h2 className="mt-1 text-lg font-semibold">
                                {starter.title}
                            </h2>
                            <p className="mt-1 flex-1 text-sm text-muted-foreground">
                                {starter.description}
                            </p>
                            <Button
                                type="button"
                                variant="outline"
                                className="mt-4 self-start"
                                disabled={adding !== null}
                                aria-label={`Add ${starter.title}`}
                                onClick={() => {
                                    setAdding(starter.slug);
                                    router.post(
                                        storeStarter(),
                                        { starter: starter.slug },
                                        { onFinish: () => setAdding(null) },
                                    );
                                }}
                            >
                                {adding === starter.slug && <Spinner />}
                                Add
                            </Button>
                        </article>
                    </li>
                ))}
            </ul>
        </section>
    );
}

function OwnText() {
    return (
        <section className="rounded-lg border bg-card p-6">
            <h2 className="text-lg font-semibold">
                A prayer, a poem, a confession, or anything else
            </h2>
            <p className="mt-2 text-muted-foreground">
                Paste it in or upload a file. It’s split into cards you can
                adjust, and you can give each card a question to answer, like a
                catechism.
            </p>
            <Button asChild className="mt-4">
                <Link href={createDocument()}>Paste or upload a text</Link>
            </Button>
        </section>
    );
}

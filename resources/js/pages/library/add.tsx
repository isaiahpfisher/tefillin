import { Form, Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    BookOpen,
    ChevronDown,
    FileText,
    ScrollText,
} from 'lucide-react';
import { Fragment, useEffect, useRef, useState } from 'react';
import LibraryController from '@/actions/App/Http/Controllers/LibraryController';
import { BiblePicker } from '@/components/bible-picker';
import type { Book, Translation } from '@/components/bible-picker';
import InputError from '@/components/input-error';
import { PassageSuggestions } from '@/components/passage-suggestions';
import type { FindRequest } from '@/components/passage-suggestions';
import { EsvNotice } from '@/components/esv-notice';
import { IndexCard } from '@/components/index-card';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import type { Found } from '@/lib/passages';
import { cn, errorProps } from '@/lib/utils';
import { create as createDocument, storeStarter } from '@/routes/documents';
import {
    add,
    index as library,
    preview as previewRoute,
} from '@/routes/library';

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

const examples = ['Psalm 23', 'John 3:16–18', 'Romans 8:28–39', 'armor of God'];

export default function AddToLibrary({
    tab,
    references,
    translations,
    default_translation_id,
    books,
    starters,
    find,
    found,
}: {
    tab: Tab;
    references: string;
    translations: Translation[];
    default_translation_id: number | null;
    books: Book[];
    starters: Starter[];
    find: FindRequest | null;
    found?: Found | null;
}) {
    const [translationId, setTranslationId] = useState(default_translation_id);
    const [browsing, setBrowsing] = useState(false);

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
                    <div className="space-y-8">
                        <div className="space-y-6">
                            <ByReference
                                // A new search fills the box with what was typed.
                                key={find?.request}
                                references={references}
                                translations={translations}
                                translationId={translationId}
                                onTranslation={setTranslationId}
                            />
                            {find && (
                                <PassageSuggestions find={find} found={found} />
                            )}
                        </div>
                        <Collapsible
                            open={browsing}
                            onOpenChange={setBrowsing}
                            className="space-y-4 border-t pt-4"
                        >
                            <CollapsibleTrigger asChild>
                                <Button variant="ghost" className="-ml-3">
                                    <ChevronDown
                                        className={cn(
                                            'transition-transform',
                                            browsing && 'rotate-180',
                                        )}
                                    />
                                    Or browse by book
                                </Button>
                            </CollapsibleTrigger>
                            <CollapsibleContent className="space-y-3">
                                <p className="text-sm text-muted-foreground">
                                    Pick a book, then tick chapters or verses.
                                    You can add from several books at once.
                                </p>
                                <BiblePicker
                                    translationId={translationId}
                                    books={books}
                                />
                            </CollapsibleContent>
                        </Collapsible>
                    </div>
                )}

                {tab === 'creeds' && <Starters starters={starters} />}

                {tab === 'own' && <OwnText />}
            </div>
        </>
    );
}

type Preview =
    | {
          status: 'passage';
          label: string;
          verse_count: number;
          verses: { chapter: number; number: number; text: string }[] | null;
          in_library: boolean;
      }
    | { status: 'description' }
    | { status: 'invalid'; message: string };

/** Looks up what a typed reference would add, a moment after typing stops. */
function usePreview(references: string, translationId: number | null) {
    const [preview, setPreview] = useState<{
        key: string;
        value: Preview | null;
    } | null>(null);
    const key = `${translationId}:${references.trim()}`;

    useEffect(() => {
        if (references.trim() === '' || translationId === null) {
            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            fetch(
                previewRoute({
                    query: { references, translation_id: translationId },
                }).url,
                {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                },
            )
                .then((response) => (response.ok ? response.json() : null))
                .then((value: Preview | null) => setPreview({ key, value }))
                .catch(() => {});
        }, 350);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [key, references, translationId]);

    // Only the answer for what's in the box now.
    return preview?.key === key ? preview.value : null;
}

function ByReference({
    references,
    translations,
    translationId,
    onTranslation,
}: {
    references: string;
    translations: Translation[];
    translationId: number | null;
    onTranslation: (id: number) => void;
}) {
    const [value, setValue] = useState(references);
    const after = useRef<'learn' | null>(null);
    const preview = usePreview(value, translationId);
    const translation = translations.find(({ id }) => id === translationId);
    const isDescription = preview?.status === 'description';

    return (
        <Form
            {...LibraryController.store.form()}
            transform={(data) => ({ ...data, after: after.current })}
            className="space-y-4"
        >
            {({ processing, errors }) => (
                <>
                    <input
                        type="hidden"
                        name="translation_id"
                        value={translationId ?? ''}
                    />
                    <div className="grid gap-2">
                        <div className="flex flex-wrap items-end justify-between gap-2">
                            <Label htmlFor="references">
                                Type a reference or what you’re looking for
                            </Label>
                            <TranslationToggle
                                translations={translations}
                                value={translationId}
                                onChange={onTranslation}
                            />
                        </div>
                        <Input
                            id="references"
                            name="references"
                            value={value}
                            onChange={(event) => setValue(event.target.value)}
                            required
                            autoFocus
                            autoComplete="off"
                            placeholder="Psalm 23, or verses about the armor of God"
                            className="h-11 text-base"
                            {...errorProps('references', errors.references)}
                        />
                        <InputError
                            id="references-error"
                            message={errors.references}
                        />
                        <InputError message={errors.translation_id} />
                        {value.trim() === '' && (
                            <p className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                                Try
                                {examples.map((example) => (
                                    <button
                                        key={example}
                                        type="button"
                                        onClick={() => setValue(example)}
                                        className="rounded-sm border bg-background px-2 py-0.5 text-foreground hover:bg-accent"
                                    >
                                        {example}
                                    </button>
                                ))}
                            </p>
                        )}
                    </div>

                    {preview?.status === 'passage' && translation && (
                        <PreviewCard
                            preview={preview}
                            code={translation.code}
                        />
                    )}
                    {preview?.status === 'invalid' && !errors.references && (
                        <p className="text-sm text-muted-foreground">
                            {preview.message}
                        </p>
                    )}
                    {isDescription && (
                        <p className="text-sm text-muted-foreground">
                            That isn’t a reference, so Claude can suggest
                            passages about it.
                        </p>
                    )}

                    <div className="flex flex-wrap gap-3">
                        {isDescription ? (
                            <Button
                                disabled={processing}
                                onClick={() => (after.current = null)}
                            >
                                {processing && <Spinner />}
                                Find passages
                            </Button>
                        ) : (
                            <>
                                <Button
                                    disabled={processing}
                                    onClick={() => (after.current = 'learn')}
                                >
                                    {processing &&
                                        after.current === 'learn' && (
                                            <Spinner />
                                        )}
                                    {preview?.status === 'passage' &&
                                    preview.in_library
                                        ? 'Learn it now'
                                        : 'Add and learn it now'}
                                </Button>
                                <Button
                                    variant="outline"
                                    disabled={processing}
                                    onClick={() => (after.current = null)}
                                >
                                    {processing && after.current === null && (
                                        <Spinner />
                                    )}
                                    Add for later
                                </Button>
                            </>
                        )}
                    </div>
                </>
            )}
        </Form>
    );
}

// One choice of translation for the whole page, starting from Settings.
function TranslationToggle({
    translations,
    value,
    onChange,
}: {
    translations: Translation[];
    value: number | null;
    onChange: (id: number) => void;
}) {
    if (translations.length <= 1) {
        return null;
    }

    return (
        <div
            role="radiogroup"
            aria-label="Translation"
            className="inline-flex rounded-md border bg-background p-0.5"
        >
            {translations.map((translation) => (
                <button
                    key={translation.id}
                    type="button"
                    role="radio"
                    aria-checked={translation.id === value}
                    title={translation.name}
                    onClick={() => onChange(translation.id)}
                    className={cn(
                        'rounded-sm px-2.5 py-1 text-sm font-medium transition-colors focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none',
                        translation.id === value
                            ? 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    {translation.code}
                </button>
            ))}
        </div>
    );
}

function PreviewCard({
    preview,
    code,
}: {
    preview: Extract<Preview, { status: 'passage' }>;
    code: string;
}) {
    const count = preview.verse_count;
    const crossesChapters =
        new Set(preview.verses?.map(({ chapter }) => chapter)).size > 1;

    return (
        <div className="space-y-3" aria-live="polite">
            <IndexCard
                reference={`${preview.label} · ${code}`}
                footer={
                    <>
                        <span>
                            {count} {count === 1 ? 'verse' : 'verses'}
                        </span>
                        {preview.in_library && (
                            <span>Already in your library</span>
                        )}
                    </>
                }
            >
                {preview.verses ? (
                    <p>
                        {preview.verses.map((verse, index) => (
                            <Fragment key={`${verse.chapter}:${verse.number}`}>
                                {index > 0 && ' '}
                                {preview.verses!.length > 1 && (
                                    <sup className="mr-1 font-sans text-xs text-muted-foreground">
                                        {crossesChapters
                                            ? `${verse.chapter}:${verse.number}`
                                            : verse.number}
                                    </sup>
                                )}
                                {verse.text}
                            </Fragment>
                        ))}
                    </p>
                ) : (
                    <p className="font-sans text-base text-muted-foreground">
                        {count > 60
                            ? 'That’s too long to show here, but you can still add it.'
                            : 'The text couldn’t load, but you can still add it.'}
                    </p>
                )}
            </IndexCard>
            {code === 'ESV' && preview.verses && <EsvNotice />}
        </div>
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
                            <p className="text-xs text-muted-foreground">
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

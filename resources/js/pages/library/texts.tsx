import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState } from 'react';
import BuiltInTextController from '@/actions/App/Http/Controllers/BuiltInTextController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { show as showDocument } from '@/routes/documents';
import { index as library } from '@/routes/library';

type Question = { number: number; question: string; added: boolean };

type Text = {
    code: string;
    title: string;
    kind: string;
    document_id: number | null;
    items: number;
    // Empty for a creed, which is added whole.
    questions: Question[];
};

export default function BuiltInTexts({ texts }: { texts: Text[] }) {
    return (
        <>
            <Head title="Catechisms and creeds" />

            <div className="w-full space-y-6 p-4 sm:p-6">
                <div>
                    <Link
                        href={library()}
                        className="mb-3 inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
                    >
                        <ArrowLeft className="size-4" />
                        Library
                    </Link>
                    <Heading
                        title="Catechisms and creeds"
                        description="These are built in. Add a whole creed, or just the catechism questions you want."
                    />
                </div>

                {texts.map((text) =>
                    text.questions.length > 0 ? (
                        <Catechism key={text.code} text={text} />
                    ) : (
                        <Creed key={text.code} text={text} />
                    ),
                )}
            </div>
        </>
    );
}

function useAddText(text: Text) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const add = (questions: number[] | null, onSuccess?: () => void) => {
        setError(null);
        router.post(
            BuiltInTextController.store.url(),
            { text: text.code, questions },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess,
                onError: (errors) => setError(Object.values(errors)[0] ?? null),
            },
        );
    };

    return { add, processing, error };
}

function Creed({ text }: { text: Text }) {
    const { add, processing, error } = useAddText(text);

    return (
        <section className="rounded-lg border bg-card px-4 py-3">
            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                <TextTitle text={text} detail={`${text.items} items`} />
                {text.document_id === null ? (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        disabled={processing}
                        aria-label={`Add ${text.title}`}
                        onClick={() => add(null)}
                    >
                        Add
                    </Button>
                ) : (
                    <LibraryLink text={text} id={text.document_id} />
                )}
            </div>
            <InputError message={error ?? undefined} />
        </section>
    );
}

function Catechism({ text }: { text: Text }) {
    const { add, processing, error } = useAddText(text);
    const [selected, setSelected] = useState<number[]>([]);

    const available = text.questions.filter((question) => !question.added);
    const added = text.questions.length - available.length;

    const toggle = (number: number, checked: boolean) =>
        setSelected((current) =>
            checked
                ? [...current, number]
                : current.filter((other) => other !== number),
        );

    return (
        <section className="rounded-lg border bg-card">
            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3">
                <TextTitle
                    text={text}
                    detail={
                        added === 0
                            ? `${text.items} questions`
                            : `${added} of ${text.items} questions added`
                    }
                />
                <span className="flex flex-wrap items-center gap-2">
                    {text.document_id !== null && (
                        <LibraryLink text={text} id={text.document_id} />
                    )}
                    {available.length > 0 && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                setSelected(
                                    available.map(
                                        (question) => question.number,
                                    ),
                                )
                            }
                        >
                            Select all
                        </Button>
                    )}
                    {selected.length > 0 && (
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            onClick={() => setSelected([])}
                        >
                            Clear
                        </Button>
                    )}
                </span>
            </div>

            <ol className="divide-y border-t">
                {text.questions.map(({ number, question, added }) => {
                    const id = `${text.code}-${number}`;

                    return (
                        <li key={number}>
                            <label
                                htmlFor={id}
                                className="flex items-start gap-3 px-4 py-3 not-has-disabled:cursor-pointer not-has-disabled:hover:bg-accent"
                            >
                                <Checkbox
                                    id={id}
                                    className="mt-1"
                                    checked={added || selected.includes(number)}
                                    disabled={added || processing}
                                    onCheckedChange={(checked) =>
                                        toggle(number, checked === true)
                                    }
                                />
                                <span className="w-14 shrink-0 pt-0.5 font-reference text-sm text-muted-foreground">
                                    Q. {number}
                                </span>
                                <span className="min-w-0 flex-1">
                                    {question}
                                </span>
                                {added && (
                                    <span className="pt-0.5 text-sm text-muted-foreground">
                                        Added
                                    </span>
                                )}
                            </label>
                        </li>
                    );
                })}
            </ol>

            {available.length > 0 && (
                <div className="sticky bottom-0 space-y-2 border-t bg-card px-4 py-3">
                    <InputError message={error ?? undefined} />
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <p
                            className="text-sm text-muted-foreground"
                            role="status"
                        >
                            {selected.length === 0
                                ? 'No questions selected yet.'
                                : `${selected.length} ${selected.length === 1 ? 'question' : 'questions'} selected.`}
                        </p>
                        <Button
                            type="button"
                            disabled={selected.length === 0 || processing}
                            onClick={() => add(selected, () => setSelected([]))}
                        >
                            Add to library
                        </Button>
                    </div>
                </div>
            )}
        </section>
    );
}

function TextTitle({ text, detail }: { text: Text; detail: string }) {
    return (
        <div className="min-w-0">
            <h2 className="font-semibold">{text.title}</h2>
            <p className="text-sm text-muted-foreground">
                {text.kind} · {detail}
            </p>
        </div>
    );
}

function LibraryLink({ text, id }: { text: Text; id: number }) {
    return (
        <Link
            aria-label={`Open ${text.title} in your library`}
            href={showDocument(id)}
            className="text-sm text-muted-foreground underline underline-offset-4 hover:text-foreground"
        >
            Open in library
        </Link>
    );
}

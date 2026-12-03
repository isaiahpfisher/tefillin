import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, X } from 'lucide-react';
import { useState } from 'react';
import type { MouseEvent, ReactNode } from 'react';
import LibraryController from '@/actions/App/Http/Controllers/LibraryController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectLabel,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';
import { index } from '@/routes/library';

type Translation = { id: number; code: string; name: string };

type Book = {
    number: number;
    label: string;
    chapter_label: string;
    verses: number[];
};

// Selected verses in order, keyed by book number and then chapter number.
type Selection = Record<number, Record<number, number[]>>;

type Run = { from: number; to: number };

const OLD_TESTAMENT_BOOKS = 39;

export default function Browse({
    translations,
    default_translation_id,
    books,
}: {
    translations: Translation[];
    default_translation_id: number | null;
    books: Book[];
}) {
    const [translationId, setTranslationId] = useState(
        String(default_translation_id),
    );
    const [bookNumber, setBookNumber] = useState<number | null>(null);
    const [verseChapter, setVerseChapter] = useState<number | null>(null);
    const [selection, setSelection] = useState<Selection>({});
    const [anchor, setAnchor] = useState<number | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [processing, setProcessing] = useState(false);

    const book = books.find((candidate) => candidate.number === bookNumber);
    const singleChapter = book?.verses.length === 1;
    const openChapter = singleChapter ? 1 : verseChapter;
    const chapters = (book && selection[book.number]) ?? {};

    const setChapter = (book: Book, chapter: number, verses: number[]) =>
        setSelection((current) => ({
            ...current,
            [book.number]: { ...current[book.number], [chapter]: verses },
        }));

    const toggleChapter = (book: Book, chapter: number) =>
        setChapter(
            book,
            chapter,
            chapters[chapter]?.length === book.verses[chapter - 1]
                ? []
                : allVerses(book, chapter),
        );

    const toggleVerse = (
        book: Book,
        chapter: number,
        verse: number,
        event: MouseEvent,
    ) => {
        const verses = chapters[chapter] ?? [];

        if (event.shiftKey && anchor !== null) {
            setChapter(
                book,
                chapter,
                sorted([
                    ...verses,
                    ...numbersBetween(
                        Math.min(anchor, verse),
                        Math.max(anchor, verse),
                    ),
                ]),
            );
        } else {
            setChapter(
                book,
                chapter,
                verses.includes(verse)
                    ? verses.filter((other) => other !== verse)
                    : sorted([...verses, verse]),
            );
        }

        setAnchor(verse);
    };

    const rows = selectionRows(books, selection);
    const ranges = rows.flatMap((row) => row.ranges);
    const verseCount = ranges.reduce(
        (total, range) => total + range.to - range.from + 1,
        0,
    );

    const add = () => {
        setError(null);
        router.post(
            LibraryController.addRanges.url(),
            { translation_id: Number(translationId), ranges },
            {
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onError: (errors) => setError(Object.values(errors)[0] ?? null),
            },
        );
    };

    return (
        <>
            <Head title="Browse the Bible" />

            <div className="w-full space-y-6 p-4 sm:p-6">
                <div>
                    <Link
                        href={index()}
                        className="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
                    >
                        <ArrowLeft className="size-4" />
                        Library
                    </Link>
                    <h1 className="mt-3 font-display text-4xl">
                        Browse the Bible
                    </h1>
                    <p className="mt-1 text-muted-foreground">
                        Pick a book, then check off chapters or verses. You can
                        add from several books at once.
                    </p>
                </div>

                <div className="grid gap-3 rounded-lg border bg-card p-4 sm:flex">
                    {translations.length > 1 && (
                        <div className="grid gap-2">
                            <Label htmlFor="translation">Translation</Label>
                            <Select
                                value={translationId}
                                onValueChange={setTranslationId}
                            >
                                <SelectTrigger
                                    id="translation"
                                    className="w-full sm:w-28"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {translations.map((translation) => (
                                        <SelectItem
                                            key={translation.id}
                                            value={String(translation.id)}
                                        >
                                            {translation.code}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    )}

                    <div className="grid flex-1 gap-2">
                        <Label htmlFor="book">Book</Label>
                        <Select
                            value={bookNumber ? String(bookNumber) : undefined}
                            onValueChange={(value) => {
                                setBookNumber(Number(value));
                                setVerseChapter(null);
                                setAnchor(null);
                            }}
                        >
                            <SelectTrigger id="book" className="w-full">
                                <SelectValue placeholder="Choose a book" />
                            </SelectTrigger>
                            <SelectContent>
                                <BookGroup
                                    title="Old Testament"
                                    books={books.slice(0, OLD_TESTAMENT_BOOKS)}
                                />
                                <BookGroup
                                    title="New Testament"
                                    books={books.slice(OLD_TESTAMENT_BOOKS)}
                                />
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                {book && !singleChapter && (
                    <section className="space-y-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="font-semibold">
                                Chapters in {book.label}
                            </h2>
                            <div className="flex gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        setSelection((current) => ({
                                            ...current,
                                            [book.number]: Object.fromEntries(
                                                book.verses.map((_, index) => [
                                                    index + 1,
                                                    allVerses(book, index + 1),
                                                ]),
                                            ),
                                        }))
                                    }
                                >
                                    Select all
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() =>
                                        setSelection((current) => ({
                                            ...current,
                                            [book.number]: {},
                                        }))
                                    }
                                >
                                    Clear
                                </Button>
                            </div>
                        </div>

                        <NumberGrid>
                            {book.verses.map((count, index) => {
                                const chapter = index + 1;
                                const selected = chapters[chapter]?.length ?? 0;

                                return (
                                    <NumberButton
                                        key={chapter}
                                        label={`${book.chapter_label} ${chapter}`}
                                        value={chapter}
                                        state={
                                            selected === 0
                                                ? 'off'
                                                : selected === count
                                                  ? 'on'
                                                  : 'partial'
                                        }
                                        onClick={() =>
                                            toggleChapter(book, chapter)
                                        }
                                    />
                                );
                            })}
                        </NumberGrid>

                        <div className="grid gap-2 sm:max-w-xs">
                            <Label htmlFor="verse-chapter">
                                Only want some verses?
                            </Label>
                            <Select
                                value={
                                    verseChapter
                                        ? String(verseChapter)
                                        : undefined
                                }
                                onValueChange={(value) => {
                                    setVerseChapter(Number(value));
                                    setAnchor(null);
                                }}
                            >
                                <SelectTrigger id="verse-chapter">
                                    <SelectValue placeholder="Choose a chapter" />
                                </SelectTrigger>
                                <SelectContent>
                                    {book.verses.map((_, index) => (
                                        <SelectItem
                                            key={index}
                                            value={String(index + 1)}
                                        >
                                            {book.chapter_label} {index + 1}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </section>
                )}

                {book && openChapter && (
                    <VersePicker
                        title={
                            singleChapter
                                ? `Verses in ${book.label}`
                                : `Verses in ${book.chapter_label} ${openChapter}`
                        }
                        count={book.verses[openChapter - 1]}
                        selected={chapters[openChapter] ?? []}
                        onToggle={(verse, event) =>
                            toggleVerse(book, openChapter, verse, event)
                        }
                        onChange={(verses) =>
                            setChapter(book, openChapter, verses)
                        }
                    />
                )}

                <div className="sticky bottom-0 space-y-3 border-t bg-background py-3">
                    {rows.length > 0 && (
                        <ul className="flex max-h-28 flex-wrap gap-1.5 overflow-y-auto">
                            {rows.map((row) => (
                                <li
                                    key={row.key}
                                    className="flex items-center gap-1 rounded-md border bg-card py-0.5 pr-1 pl-2 text-sm"
                                >
                                    {row.label}
                                    <button
                                        type="button"
                                        aria-label={`Remove ${row.label}`}
                                        onClick={() =>
                                            setSelection((current) =>
                                                row.remove(current),
                                            )
                                        }
                                        className="rounded-sm p-0.5 text-muted-foreground hover:bg-accent hover:text-accent-foreground"
                                    >
                                        <X className="size-3.5" />
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}

                    <InputError message={error ?? undefined} />

                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <p
                            className="text-sm text-muted-foreground"
                            role="status"
                        >
                            {verseCount === 0
                                ? 'Nothing selected yet.'
                                : `${verseCount} ${verseCount === 1 ? 'verse' : 'verses'} selected.`}
                        </p>
                        <Button
                            type="button"
                            disabled={ranges.length === 0 || processing}
                            onClick={add}
                        >
                            Add to library
                        </Button>
                    </div>
                </div>
            </div>
        </>
    );
}

function BookGroup({ title, books }: { title: string; books: Book[] }) {
    return (
        <SelectGroup>
            <SelectLabel>{title}</SelectLabel>
            {books.map((book) => (
                <SelectItem key={book.number} value={String(book.number)}>
                    {book.label}
                </SelectItem>
            ))}
        </SelectGroup>
    );
}

function VersePicker({
    title,
    count,
    selected,
    onToggle,
    onChange,
}: {
    title: string;
    count: number;
    selected: number[];
    onToggle: (verse: number, event: MouseEvent) => void;
    onChange: (verses: number[]) => void;
}) {
    const hasGaps = toRuns(selected).length > 1;

    return (
        <section className="space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="font-semibold">{title}</h2>
                <div className="flex flex-wrap gap-2">
                    {hasGaps && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                onChange(
                                    numbersBetween(
                                        selected[0],
                                        selected[selected.length - 1],
                                    ),
                                )
                            }
                        >
                            Fill in between
                        </Button>
                    )}
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => onChange(numbersBetween(1, count))}
                    >
                        Select all
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={() => onChange([])}
                    >
                        Clear
                    </Button>
                </div>
            </div>

            <NumberGrid>
                {numbersBetween(1, count).map((verse) => (
                    <NumberButton
                        key={verse}
                        label={`Verse ${verse}`}
                        value={verse}
                        state={selected.includes(verse) ? 'on' : 'off'}
                        onClick={(event) => onToggle(verse, event)}
                    />
                ))}
            </NumberGrid>

            <p className="text-sm text-muted-foreground">
                Verses next to each other become a passage. To select a range,
                check the first and last, then choose Fill in between, or
                Shift-click.
            </p>
        </section>
    );
}

function NumberGrid({ children }: { children: ReactNode }) {
    return (
        <div className="grid grid-cols-[repeat(auto-fill,minmax(2.75rem,1fr))] gap-1.5">
            {children}
        </div>
    );
}

function NumberButton({
    label,
    value,
    state,
    onClick,
}: {
    label: string;
    value: number;
    state: 'on' | 'off' | 'partial';
    onClick: (event: MouseEvent) => void;
}) {
    return (
        <button
            type="button"
            aria-label={state === 'partial' ? `${label}, some verses` : label}
            aria-pressed={state === 'partial' ? 'mixed' : state === 'on'}
            onClick={onClick}
            className={cn(
                'relative h-10 rounded-md border text-sm tabular-nums transition-colors outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50',
                state === 'on'
                    ? 'border-primary bg-primary text-primary-foreground'
                    : 'bg-card hover:bg-accent hover:text-accent-foreground',
                state === 'partial' && 'border-primary font-semibold',
            )}
        >
            {value}
            {state === 'partial' && (
                <span
                    aria-hidden="true"
                    className="absolute inset-x-2 bottom-1 h-0.5 bg-primary"
                />
            )}
        </button>
    );
}

function numbersBetween(from: number, to: number) {
    return Array.from({ length: to - from + 1 }, (_, offset) => from + offset);
}

function allVerses(book: Book, chapter: number) {
    return numbersBetween(1, book.verses[chapter - 1]);
}

function sorted(verses: number[]) {
    return [...new Set(verses)].sort((a, b) => a - b);
}

function toRuns(verses: number[]) {
    const runs: Run[] = [];

    for (const verse of verses) {
        const last = runs[runs.length - 1];

        if (last && last.to + 1 === verse) {
            last.to = verse;
        } else {
            runs.push({ from: verse, to: verse });
        }
    }

    return runs;
}

// Matches how the server names ranges, so what's listed is what gets added.
function runLabel(book: Book, chapter: number, run: Run) {
    const whole = run.from === 1 && run.to === book.verses[chapter - 1];
    const verses =
        run.from === run.to ? `${run.from}` : `${run.from}–${run.to}`;

    if (book.verses.length === 1) {
        return whole ? book.label : `${book.label} ${verses}`;
    }

    return whole
        ? `${book.chapter_label} ${chapter}`
        : `${book.chapter_label} ${chapter}:${verses}`;
}

// One row per range, except a whole book, which would otherwise be a row for
// every chapter.
function selectionRows(books: Book[], selection: Selection) {
    return books.flatMap((book) => {
        const chapters = selection[book.number] ?? {};
        const ranges = book.verses.flatMap((_, index) =>
            toRuns(chapters[index + 1] ?? []).map((run) => ({
                book: book.number,
                chapter: index + 1,
                ...run,
            })),
        );
        const wholeBook =
            book.verses.length > 1 &&
            book.verses.every(
                (count, index) => chapters[index + 1]?.length === count,
            );

        if (wholeBook) {
            return [
                {
                    key: `${book.number}`,
                    label: `${book.label}, all ${book.verses.length} chapters`,
                    ranges,
                    remove: (current: Selection): Selection => ({
                        ...current,
                        [book.number]: {},
                    }),
                },
            ];
        }

        return ranges.map((range) => ({
            key: `${book.number}:${range.chapter}:${range.from}`,
            label: runLabel(book, range.chapter, range),
            ranges: [range],
            remove: (current: Selection): Selection => ({
                ...current,
                [book.number]: {
                    ...current[book.number],
                    [range.chapter]: current[book.number][range.chapter].filter(
                        (verse) => verse < range.from || verse > range.to,
                    ),
                },
            }),
        }));
    });
}

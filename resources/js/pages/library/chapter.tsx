import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { DueLabel } from '@/components/due-label';
import { EsvNotice } from '@/components/esv-notice';
import { ItemActions } from '@/components/item-actions';
import { Button } from '@/components/ui/button';
import {
    passage as passageHistory,
    unit as unitHistory,
} from '@/routes/history';
import { index } from '@/routes/library';
import { create as recite } from '@/routes/recitations';

type Scheduled = { due_on: string | null; is_due: boolean };

type Passage = Scheduled & { id: number; label: string; verses: number };

type Verse = Scheduled & {
    id: number;
    verse: number;
    in_passage: boolean;
    text: string | null;
};

export default function Chapter({
    translation,
    label,
    text_available,
    passages,
    verses,
}: {
    translation: { code: string; name: string; is_esv: boolean };
    label: string;
    text_available: boolean;
    passages: Passage[];
    verses: Verse[];
}) {
    return (
        <>
            <Head title={`${label} (${translation.code})`} />

            <div className="w-full space-y-8 p-4 sm:p-6">
                <div>
                    <Link
                        href={index()}
                        className="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
                    >
                        <ArrowLeft className="size-4" />
                        Library
                    </Link>
                    <h1 className="mt-3 font-display text-4xl">{label}</h1>
                    <p className="mt-1 font-reference text-sm text-muted-foreground">
                        {translation.name}
                    </p>
                </div>

                {passages.length > 0 && (
                    <section>
                        <h2 className="mb-2 font-semibold">Passages</h2>
                        <ul className="divide-y rounded-lg border bg-card">
                            {passages.map((passage) => (
                                <li
                                    key={passage.id}
                                    className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-3"
                                >
                                    <span className="font-medium">
                                        {passage.label}
                                        <span className="ml-2 text-sm font-normal text-muted-foreground">
                                            {passage.verses} verses
                                        </span>
                                    </span>
                                    <span className="flex items-center gap-3">
                                        <DueLabel
                                            dueOn={passage.due_on}
                                            isDue={passage.is_due}
                                        />
                                        {passage.due_on && (
                                            <Link
                                                aria-label={`History of ${passage.label}`}
                                                href={passageHistory(
                                                    passage.id,
                                                )}
                                                className="text-sm text-muted-foreground underline underline-offset-4 hover:text-foreground"
                                            >
                                                History
                                            </Link>
                                        )}
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="outline"
                                        >
                                            <Link
                                                aria-label={`Recite ${passage.label}`}
                                                href={recite({
                                                    query: {
                                                        passage: passage.id,
                                                    },
                                                })}
                                            >
                                                Recite
                                            </Link>
                                        </Button>
                                        <ItemActions
                                            type="passage"
                                            id={passage.id}
                                            label={passage.label}
                                        />
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <section>
                    <h2 className="mb-2 font-semibold">Verses</h2>

                    {!text_available && (
                        <p className="mb-2 text-sm text-destructive-foreground">
                            The text couldn't be loaded right now. Your verses
                            and schedule are unaffected.
                        </p>
                    )}

                    <ol className="divide-y rounded-lg border bg-card">
                        {verses.map((verse) => (
                            <li
                                key={verse.id}
                                className="grid grid-cols-[2rem_1fr] gap-x-2 gap-y-1 px-4 py-3 sm:grid-cols-[2rem_1fr_auto] sm:gap-x-4"
                            >
                                <span className="pt-1 font-reference text-sm text-muted-foreground">
                                    {verse.verse}
                                </span>
                                <p className="min-w-0 font-scripture text-lg leading-relaxed">
                                    {verse.text ?? `Verse ${verse.verse}`}
                                </p>
                                <span className="col-start-2 flex items-center gap-3 sm:col-start-3 sm:self-start">
                                    <DueLabel
                                        dueOn={verse.due_on}
                                        isDue={verse.is_due}
                                    />
                                    {verse.due_on && (
                                        <Link
                                            aria-label={`History of verse ${verse.verse}`}
                                            href={unitHistory(verse.id)}
                                            className="text-sm text-muted-foreground underline underline-offset-4 hover:text-foreground"
                                        >
                                            History
                                        </Link>
                                    )}
                                    <Button asChild size="sm" variant="outline">
                                        <Link
                                            aria-label={`Recite verse ${verse.verse}`}
                                            href={recite({
                                                query: { units: [verse.id] },
                                            })}
                                        >
                                            Recite
                                        </Link>
                                    </Button>
                                    {!verse.in_passage && (
                                        <ItemActions
                                            type="unit"
                                            id={verse.id}
                                            label={`Verse ${verse.verse}`}
                                        />
                                    )}
                                </span>
                            </li>
                        ))}
                    </ol>
                </section>

                {translation.is_esv && <EsvNotice />}
            </div>
        </>
    );
}

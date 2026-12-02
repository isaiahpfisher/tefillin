import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { DueLabel } from '@/components/due-label';
import { ItemActions } from '@/components/item-actions';
import { Button } from '@/components/ui/button';
import {
    passage as passageHistory,
    unit as unitHistory,
} from '@/routes/history';
import { index as builtInTexts } from '@/routes/built-in-texts';
import { edit } from '@/routes/documents';
import { index as library } from '@/routes/library';
import { create as recite } from '@/routes/recitations';

type Scheduled = { due_on: string | null; is_due: boolean };

type Unit = Scheduled & {
    id: number;
    question_number: number | null;
    prompt: string | null;
    text: string;
};

type Section = {
    id: number;
    title: string | null;
    passage: (Scheduled & { id: number }) | null;
    units: Unit[];
};

export default function ShowDocument({
    id,
    title,
    built_in,
    has_more,
    sections,
}: {
    id: number;
    is_esv: boolean;
    title: string;
    built_in: boolean;
    has_more: boolean;
    sections: Section[];
}) {
    return (
        <>
            <Head title={title} />

            <div className="w-full space-y-8 p-4 sm:p-6">
                <div>
                    <Link
                        href={library()}
                        className="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
                    >
                        <ArrowLeft className="size-4" />
                        Library
                    </Link>
                    <div className="mt-3 flex items-start justify-between gap-3">
                        <h1 className="font-display text-4xl text-balance">
                            {title}
                        </h1>
                        <span className="flex items-center gap-2">
                            {!built_in && (
                                <Button asChild size="sm" variant="outline">
                                    <Link href={edit(id)}>Edit</Link>
                                </Button>
                            )}
                            {has_more && (
                                <Button asChild size="sm" variant="outline">
                                    <Link href={builtInTexts()}>
                                        Add questions
                                    </Link>
                                </Button>
                            )}
                            <ItemActions
                                type="document"
                                id={id}
                                label={title}
                            />
                        </span>
                    </div>
                </div>

                {sections.map((section) => (
                    <section key={section.id} className="space-y-2">
                        <div className="flex flex-wrap items-baseline justify-between gap-x-4">
                            <h2 className="font-semibold">
                                {section.title ??
                                    (sections.length > 1
                                        ? 'Untitled section'
                                        : 'All items')}
                                <span className="ml-2 text-sm font-normal text-muted-foreground">
                                    {section.units.length}{' '}
                                    {section.units.length === 1
                                        ? 'item'
                                        : 'items'}
                                </span>
                            </h2>
                            {section.passage && (
                                <span className="flex items-center gap-3 text-sm text-muted-foreground">
                                    <span>
                                        As a whole:{' '}
                                        <DueLabel
                                            dueOn={section.passage.due_on}
                                            isDue={section.passage.is_due}
                                        />
                                    </span>
                                    {section.passage.due_on && (
                                        <Link
                                            aria-label={`History of ${section.title ?? title}`}
                                            href={passageHistory(
                                                section.passage.id,
                                            )}
                                            className="underline underline-offset-4 hover:text-foreground"
                                        >
                                            History
                                        </Link>
                                    )}
                                    <Button asChild size="sm" variant="outline">
                                        <Link
                                            aria-label={`Recite all of ${section.title ?? title}`}
                                            href={recite({
                                                query: {
                                                    passage: section.passage.id,
                                                },
                                            })}
                                        >
                                            Recite all
                                        </Link>
                                    </Button>
                                </span>
                            )}
                        </div>

                        <ol className="divide-y rounded-lg border bg-card">
                            {section.units.map((unit, index) => (
                                <li
                                    key={unit.id}
                                    className="grid gap-x-4 gap-y-1 px-4 py-3 sm:grid-cols-[1fr_auto]"
                                >
                                    <div className="min-w-0">
                                        {unit.prompt && (
                                            <p className="mb-1 font-medium">
                                                {unit.question_number && (
                                                    <span className="mr-2 font-reference text-sm font-normal text-muted-foreground">
                                                        Q.{' '}
                                                        {unit.question_number}
                                                    </span>
                                                )}
                                                {unit.prompt}
                                            </p>
                                        )}
                                        <p className="font-scripture text-lg leading-relaxed">
                                            {unit.text}
                                        </p>
                                    </div>
                                    <span className="flex items-center gap-3 sm:self-start">
                                        <DueLabel
                                            dueOn={unit.due_on}
                                            isDue={unit.is_due}
                                        />
                                        {unit.due_on && (
                                            <Link
                                                aria-label={`History of ${unit.prompt ?? `item ${index + 1}`}`}
                                                href={unitHistory(unit.id)}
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
                                                aria-label={`Recite ${unit.prompt ?? `item ${index + 1}`}`}
                                                href={recite({
                                                    query: {
                                                        units: [unit.id],
                                                    },
                                                })}
                                            >
                                                Recite
                                            </Link>
                                        </Button>
                                    </span>
                                </li>
                            ))}
                        </ol>
                    </section>
                ))}
            </div>
        </>
    );
}

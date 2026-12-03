import { Head, Link } from '@inertiajs/react';
import { ChevronDown, Pencil } from 'lucide-react';
import { useState } from 'react';
import { EsvNotice } from '@/components/esv-notice';
import { ItemActions } from '@/components/item-actions';
import { MemoryBar, progressText } from '@/components/memory-bar';
import type { Progress } from '@/components/memory-bar';
import { ReciteButtons, ReciteHeader } from '@/components/recite-header';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { UnitList } from '@/components/unit-list';
import type { ListedUnit } from '@/components/unit-list';
import { cn } from '@/lib/utils';
import { destroy, edit } from '@/routes/documents';

type Section = {
    id: number;
    title: string | null;
    progress: Progress;
    units: ListedUnit[];
};

export default function ShowDocument({
    id,
    is_esv,
    title,
    threshold,
    progress,
    sections,
}: {
    id: number;
    is_esv: boolean;
    title: string;
    threshold: number;
    progress: Progress;
    sections: Section[];
}) {
    const single = sections.length === 1 ? sections[0] : null;
    const ids = (units: ListedUnit[]) => units.map((unit) => unit.id);
    const due = (units: ListedUnit[]) =>
        ids(units.filter((unit) => unit.is_due));
    const cards = progress.items;

    return (
        <>
            <Head title={title} />

            <div className="w-full space-y-10 p-4 sm:p-6">
                <ReciteHeader
                    title={title}
                    subtitle={
                        single
                            ? `${cards} ${cards === 1 ? 'card' : 'cards'}`
                            : `${cards} cards in ${sections.length} sections`
                    }
                    progress={progress}
                    // A recitation stays within one section.
                    all={single ? ids(single.units) : undefined}
                    due={single ? due(single.units) : undefined}
                    noun="card"
                    actions={
                        <ItemActions
                            label={title}
                            removeUrl={destroy(id).url}
                            removeWhat="all of its cards"
                        >
                            <DropdownMenuItem asChild>
                                <Link href={edit(id)}>
                                    <Pencil />
                                    Edit text
                                </Link>
                            </DropdownMenuItem>
                        </ItemActions>
                    }
                />

                {sections.map((section, index) =>
                    single ? (
                        <UnitList
                            key={section.id}
                            units={section.units}
                            noun="card"
                            threshold={threshold}
                        />
                    ) : (
                        <DocumentSection
                            key={section.id}
                            section={section}
                            threshold={threshold}
                            // A long catechism opens on what's in progress.
                            startOpen={
                                index === 0 ||
                                section.progress.new < section.progress.items
                            }
                        />
                    ),
                )}

                {is_esv && <EsvNotice />}
            </div>
        </>
    );
}

function DocumentSection({
    section,
    threshold,
    startOpen,
}: {
    section: Section;
    threshold: number;
    startOpen: boolean;
}) {
    const [open, setOpen] = useState(startOpen);
    const all = section.units.map((unit) => unit.id);
    const due = section.units
        .filter((unit) => unit.is_due)
        .map((unit) => unit.id);
    const listId = `section-${section.id}`;

    return (
        <section className="space-y-4">
            <div className="flex flex-wrap items-end justify-between gap-4 border-b pb-3">
                <div className="min-w-0 flex-1 basis-64 space-y-1.5">
                    <h2 className="font-display text-2xl">
                        {section.title ?? 'Untitled section'}
                    </h2>
                    <MemoryBar progress={section.progress} />
                    <p className="text-sm text-muted-foreground">
                        {progressText(section.progress)}
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        type="button"
                        variant="ghost"
                        aria-expanded={open}
                        aria-controls={listId}
                        onClick={() => setOpen(!open)}
                    >
                        <ChevronDown
                            className={cn(
                                'transition-transform',
                                open && 'rotate-180',
                            )}
                        />
                        {open ? 'Hide cards' : 'Show cards'}
                    </Button>
                    <ReciteButtons
                        all={all}
                        due={due}
                        noun="card"
                        size="default"
                    />
                </div>
            </div>

            <div id={listId} hidden={!open}>
                {open && (
                    <UnitList
                        units={section.units}
                        noun="card"
                        threshold={threshold}
                    />
                )}
            </div>
        </section>
    );
}

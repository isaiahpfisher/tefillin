import { Head, Link } from '@inertiajs/react';
import { ChevronDown, Pencil } from 'lucide-react';
import { useState } from 'react';
import { EsvNotice } from '@/components/esv-notice';
import { ItemActions } from '@/components/item-actions';
import { progressText } from '@/components/memory-bar';
import type { Progress } from '@/components/memory-bar';
import { ReciteHeader, SectionAction } from '@/components/recite-header';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { ListToolbar, UnitList, useListView } from '@/components/unit-list';
import type { ListView, ListedUnit } from '@/components/unit-list';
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
    progress,
    sections,
}: {
    id: number;
    is_esv: boolean;
    title: string;
    progress: Progress;
    sections: Section[];
}) {
    const [view, setView] = useListView();
    const single = sections.length === 1 ? sections[0] : null;
    const ids = (units: ListedUnit[]) => units.map((unit) => unit.id);
    const due = (units: ListedUnit[]) =>
        ids(units.filter((unit) => unit.is_due));
    const fresh = (units: ListedUnit[]) =>
        ids(units.filter((unit) => unit.status === 'new'));
    const cards = progress.items;
    const started = (section: Section) =>
        section.progress.new < section.progress.items;
    // The section with reviews due, and the one to learn from next.
    const focus = sections.find((section) => section.progress.due > 0);
    const next =
        (focus && focus.progress.new > 0 ? focus : undefined) ??
        sections.find(
            (section) => started(section) && section.progress.new > 0,
        ) ??
        sections.find((section) => section.progress.new > 0);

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
                    // A recitation stays within one section, so a text in
                    // sections aims its buttons at the one in progress.
                    all={single ? ids(single.units) : []}
                    due={due(focus?.units ?? [])}
                    fresh={fresh(next?.units ?? [])}
                    scope={
                        single
                            ? undefined
                            : {
                                  due: focus?.title ?? undefined,
                                  fresh: next?.title ?? undefined,
                              }
                    }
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

                <div className="space-y-4">
                    <ListToolbar view={view} onChange={setView} noun="card" />

                    {single ? (
                        <UnitList
                            units={single.units}
                            noun="card"
                            view={view}
                        />
                    ) : (
                        <SectionList sections={sections} view={view} />
                    )}
                </div>

                {is_esv && <EsvNotice />}
            </div>
        </>
    );
}

/**
 * A long text, such as a catechism, as one line per section. Only what's in
 * progress opens, and a run of sections not yet started folds into one line.
 */
function SectionList({
    sections,
    view,
}: {
    sections: Section[];
    view: ListView;
}) {
    const started = (section: Section) =>
        section.progress.new < section.progress.items;
    const inProgress = sections.filter(
        (section) =>
            section.progress.due > 0 ||
            (started(section) && section.progress.new > 0),
    );
    // With nothing in progress, open the next one to start.
    const opened = new Set(
        (inProgress.length > 0
            ? inProgress
            : sections.filter((section) => section.progress.new > 0).slice(0, 1)
        ).map((section) => section.id),
    );

    // After the last section begun, show two not yet started and fold the rest.
    const lastStarted = sections.findLastIndex(started);
    const foldFrom = Math.max(lastStarted + 1, 0) + 2;
    const folded =
        sections.length - foldFrom >= 2 ? sections.slice(foldFrom) : [];
    const shown = sections.slice(0, sections.length - folded.length);
    const [unfolded, setUnfolded] = useState(false);

    return (
        <div className="border-t">
            {(unfolded ? sections : shown).map((section) => (
                <DocumentSection
                    key={section.id}
                    section={section}
                    view={view}
                    startOpen={opened.has(section.id)}
                />
            ))}
            {folded.length > 0 && !unfolded && (
                <button
                    type="button"
                    onClick={() => setUnfolded(true)}
                    className="flex w-full items-center gap-3 border-b py-3 text-left text-sm text-muted-foreground hover:text-foreground"
                >
                    <ChevronDown className="size-4" />
                    {folded.length} more sections, all new
                </button>
            )}
        </div>
    );
}

function DocumentSection({
    section,
    view,
    startOpen,
}: {
    section: Section;
    view: ListView;
    startOpen: boolean;
}) {
    const [open, setOpen] = useState(startOpen);
    const ids = (units: ListedUnit[]) => units.map((unit) => unit.id);
    const title = section.title ?? 'Untitled section';
    const listId = `section-${section.id}`;
    const summary = progressText(section.progress);

    return (
        <section className="border-b">
            <div className="flex items-center gap-2 py-2">
                <h2 className="min-w-0 flex-1">
                    <button
                        type="button"
                        aria-expanded={open}
                        aria-controls={listId}
                        onClick={() => setOpen(!open)}
                        className="flex w-full items-center gap-3 rounded-sm py-1 text-left focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                    >
                        <ChevronDown
                            aria-hidden="true"
                            className={cn(
                                'size-4 shrink-0 text-muted-foreground transition-transform',
                                open && 'rotate-180',
                            )}
                        />
                        <span className="min-w-0">
                            <span className="font-semibold">{title}</span>
                            {summary && (
                                <span className="block text-sm text-muted-foreground sm:inline">
                                    <span className="hidden sm:inline">
                                        {' '}
                                        ·{' '}
                                    </span>
                                    {summary}
                                </span>
                            )}
                        </span>
                    </button>
                </h2>
                <SectionAction
                    title={title}
                    all={ids(section.units)}
                    due={ids(section.units.filter((unit) => unit.is_due))}
                    fresh={ids(
                        section.units.filter((unit) => unit.status === 'new'),
                    )}
                    noun="card"
                />
            </div>

            <div id={listId} hidden={!open} className="pb-4">
                {open && (
                    <UnitList units={section.units} noun="card" view={view} />
                )}
            </div>
        </section>
    );
}

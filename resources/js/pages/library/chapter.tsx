import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { EsvNotice } from '@/components/esv-notice';
import { ItemActions } from '@/components/item-actions';
import type { Progress } from '@/components/memory-bar';
import { ReciteHeader } from '@/components/recite-header';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { ListToolbar, UnitList, useListView } from '@/components/unit-list';
import type { ListedUnit } from '@/components/unit-list';
import { add, destroyChapter, destroyVerse } from '@/routes/library';

type Verse = Omit<ListedUnit, 'number' | 'prompt'> & { verse: number };

export default function Chapter({
    translation,
    book,
    chapter,
    label,
    chapter_label,
    total,
    text_available,
    progress,
    verses,
}: {
    translation: { code: string; name: string; is_esv: boolean };
    book: number;
    chapter: number;
    label: string;
    chapter_label: string;
    total: number;
    text_available: boolean;
    progress: Progress;
    verses: Verse[];
}) {
    const [view, setView] = useListView();
    const units: ListedUnit[] = verses.map((verse) => ({
        ...verse,
        number: verse.verse,
        prompt: null,
    }));
    const missing = total - verses.length;

    return (
        <>
            <Head title={`${label} (${translation.code})`} />

            <div className="w-full space-y-8 p-4 sm:p-6">
                <ReciteHeader
                    title={label}
                    subtitle={`${translation.name} (${translation.code}) · ${verses.length === total ? `all ${total} verses` : verses.length === 1 ? '1 verse' : `${verses.length} verses`}`}
                    progress={progress}
                    all={units.map((unit) => unit.id)}
                    due={units
                        .filter((unit) => unit.is_due)
                        .map((unit) => unit.id)}
                    fresh={units
                        .filter((unit) => unit.status === 'new')
                        .map((unit) => unit.id)}
                    noun="verse"
                    actions={
                        <ItemActions
                            label={label}
                            removeUrl={
                                destroyChapter({
                                    translation: translation.code,
                                    bookNumber: book,
                                    chapter,
                                }).url
                            }
                            removeWhat={`its ${verses.length === 1 ? 'verse' : `${verses.length} verses`}`}
                        >
                            {missing > 0 && (
                                <DropdownMenuItem asChild>
                                    <Link
                                        href={add({
                                            query: {
                                                references: chapter_label,
                                            },
                                        })}
                                    >
                                        <Plus />
                                        Add the rest of the chapter
                                    </Link>
                                </DropdownMenuItem>
                            )}
                        </ItemActions>
                    }
                />

                {!text_available && (
                    <p className="text-sm text-destructive-foreground">
                        The text couldn’t be loaded right now. Your verses and
                        schedule are unaffected.
                    </p>
                )}

                <div className="space-y-2">
                    <ListToolbar view={view} onChange={setView} noun="verse" />
                    <UnitList
                        units={units}
                        noun="verse"
                        view={view}
                        removeUrl={(unit) => destroyVerse(unit.id).url}
                    />
                </div>

                {translation.is_esv && <EsvNotice />}
            </div>
        </>
    );
}

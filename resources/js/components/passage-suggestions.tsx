import { Deferred, router } from '@inertiajs/react';
import { Fragment, useState } from 'react';
import LibraryController from '@/actions/App/Http/Controllers/LibraryController';
import { EsvNotice } from '@/components/esv-notice';
import { IndexCard } from '@/components/index-card';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Spinner } from '@/components/ui/spinner';
import { initiallyTicked, selection } from '@/lib/passages';
import type { Found, FoundPassage } from '@/lib/passages';
import { cn } from '@/lib/utils';

export type FindRequest = {
    request: string;
    translation: { id: number; code: string; is_esv: boolean };
};

// Passages Claude suggested for a description typed in place of a reference
// (§4.4). The text on each card is ours, never Claude's, so the user can see
// exactly what they'd add.
export function PassageSuggestions({
    find,
    found,
}: {
    find: FindRequest;
    found: Found | null | undefined;
}) {
    return (
        <section aria-live="polite" className="space-y-4">
            <Deferred
                data="found"
                fallback={
                    <p className="flex items-center gap-2 text-muted-foreground">
                        <Spinner />
                        Looking for passages about “{find.request}”…
                    </p>
                }
            >
                {found && <Results find={find} found={found} />}
            </Deferred>
        </section>
    );
}

function Results({ find, found }: { find: FindRequest; found: Found }) {
    if (found.status === 'failed') {
        return (
            <div className="space-y-3">
                <p className="text-destructive-foreground">
                    Couldn’t search just now. You can try again, or type a
                    reference.
                </p>
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => router.reload({ only: ['found'] })}
                >
                    Try again
                </Button>
            </div>
        );
    }

    if (found.status !== 'found') {
        return <p className="text-muted-foreground">{found.message}</p>;
    }

    // Keyed so a new search starts with its own ticks.
    return (
        <Suggestions
            key={find.request + find.translation.id}
            find={find}
            passages={found.passages}
        />
    );
}

function Suggestions({
    find,
    passages,
}: {
    find: FindRequest;
    passages: FoundPassage[];
}) {
    const [ticked, setTicked] = useState(() => initiallyTicked(passages));
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const chosen = selection(passages, ticked);
    const code = find.translation.code;

    const toggle = (index: number, on: boolean) =>
        setTicked((current) =>
            on
                ? [...current, index].sort((a, b) => a - b)
                : current.filter((other) => other !== index),
        );

    const add = () => {
        setError(null);
        router.post(
            LibraryController.addRanges.url(),
            { translation_id: find.translation.id, ranges: chosen.ranges },
            {
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onError: (errors) => setError(Object.values(errors)[0] ?? null),
            },
        );
    };

    return (
        <div className="space-y-6">
            <div>
                <h2 className="font-semibold">
                    Passages about “{find.request}”
                </h2>
                <p className="text-sm text-muted-foreground">
                    That isn’t a reference, so Claude suggested these. Check the
                    text, untick any you don’t want, and add the rest.
                </p>
            </div>

            <ul className="space-y-6">
                {passages.map((passage, index) => {
                    const isTicked = ticked.includes(index);

                    return (
                        <li
                            key={passage.label}
                            className="grid grid-cols-[auto_1fr] gap-3"
                        >
                            <Checkbox
                                checked={isTicked}
                                onCheckedChange={(checked) =>
                                    toggle(index, checked === true)
                                }
                                aria-label={`Add ${passage.label}`}
                                className="mt-5"
                            />
                            <div className="min-w-0">
                                <IndexCard
                                    reference={`${passage.label} · ${code}`}
                                    className={cn(
                                        'transition-opacity',
                                        !isTicked && 'opacity-60',
                                    )}
                                    footer={
                                        <>
                                            <span className="font-sans">
                                                {passage.why}
                                            </span>
                                            {passage.in_library && (
                                                <span className="font-sans">
                                                    Already in your library
                                                </span>
                                            )}
                                        </>
                                    }
                                >
                                    <PassageText passage={passage} />
                                </IndexCard>
                            </div>
                        </li>
                    );
                })}
            </ul>

            {find.translation.is_esv && <EsvNotice />}

            <div className="space-y-2">
                <Button
                    type="button"
                    disabled={chosen.passages === 0 || processing}
                    onClick={add}
                >
                    {processing && <Spinner />}
                    {chosen.label}
                </Button>
                <InputError message={error ?? undefined} />
            </div>
        </div>
    );
}

// The verses, numbered, with the chapter where a passage crosses into a new one.
function PassageText({ passage }: { passage: FoundPassage }) {
    if (passage.verses === null) {
        return (
            <p className="font-sans text-base text-muted-foreground">
                The text couldn’t load, but you can still add it.
            </p>
        );
    }

    const verses = passage.verses;
    const crossesChapters =
        new Set(verses.map(({ chapter }) => chapter)).size > 1;

    return (
        <p>
            {verses.map((verse, index) => {
                const newChapter =
                    crossesChapters &&
                    (index === 0 ||
                        verse.chapter !== verses[index - 1].chapter);

                return (
                    <Fragment key={`${verse.chapter}:${verse.number}`}>
                        {index > 0 && ' '}
                        <sup className="mr-1 font-reference text-xs text-muted-foreground">
                            {newChapter
                                ? `${verse.chapter}:${verse.number}`
                                : verse.number}
                        </sup>
                        {verse.text}
                    </Fragment>
                );
            })}
        </p>
    );
}

import { Deferred, Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, ChevronDown, Mic } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { EsvNotice } from '@/components/esv-notice';
import { FocusBar, KeyHints, StepDots } from '@/components/focus-bar';
import { IndexCard } from '@/components/index-card';
import { LevelMeter } from '@/components/level-meter';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { ROUNDS, core, initial, shownAt, words } from '@/lib/fade';
import type { Shown } from '@/lib/fade';
import { follow } from '@/lib/follow-along';
import { LearnListener } from '@/lib/learn-listener';
import { cn, withTranslation } from '@/lib/utils';
import { create as recite } from '@/routes/recitations';

type LearnUnit = {
    id: number;
    /** The reference, or a card's question or place. */
    label: string;
    /** A card's question, shown above the text. */
    prompt: string | null;
    text: string | null;
};

type Aid = {
    shape: string;
    picture: string;
    watch: { words: string; tip: string }[];
};

type Props = {
    title: string;
    units: LearnUnit[];
    text_available: boolean;
    source: string;
    is_scripture: boolean;
    is_esv: boolean;
    translation: string | null;
    unit_ids: number[];
    back: { label: string; url: string };
    /** Loaded after the page, by unit id. */
    memory_aids?: Record<number, Aid | null>;
};

// Space and H are shortcuts only when nothing else would use them.
const USES_KEYS =
    'button, a, input, textarea, select, [role="menu"], [role="dialog"]';

/** A moment to see the last word inked before the round moves on. */
const ROUND_DONE_MS = 700;

/** After this many hints on one verse or card, the memory aid opens by itself. */
const HINTS_BEFORE_AID = 2;

const ROUND_HELP: Record<number, string> = {
    1: 'Read it aloud five times while the words fade. Each word is inked as you say it.',
    2: 'Some words are gone. Say it all, the gaps too.',
    3: 'Most words are gone now.',
    4: 'Only the first letters are left.',
    5: 'From memory. Each word appears as you say it.',
};

export default function Learn({
    title,
    units,
    text_available,
    source,
    is_scripture,
    is_esv,
    translation,
    unit_ids,
    back,
    memory_aids,
}: Props) {
    const { fakeServices } = usePage().props;

    const [index, setIndex] = useState(0);
    const [round, setRound] = useState(1);
    const [transcript, setTranscript] = useState('');
    const [hinted, setHinted] = useState<ReadonlySet<number>>(new Set());
    const [furthest, setFurthest] = useState(0);
    const [finished, setFinished] = useState(false);
    const [listening, setListening] = useState(false);
    const [level, setLevel] = useState(0);
    const [problem, setProblem] = useState<string | null>(null);
    const [fakeTranscript, setFakeTranscript] = useState('');

    const listener = useRef<LearnListener | null>(null);
    const fakeTranscriptRef = useRef('');
    fakeTranscriptRef.current = fakeTranscript;

    const unit = units[index];
    const list = useMemo(() => words(unit?.text ?? ''), [unit]);
    const shown = useMemo(() => shownAt(list, round), [list, round]);

    // Ink never goes back within a round, even as the transcript is revised.
    const reached = Math.max(furthest, follow(list, transcript, hinted));
    const roundDone = list.length > 0 && reached >= list.length;

    useEffect(() => {
        if (reached > furthest) {
            setFurthest(reached);
        }
    }, [reached, furthest]);

    const nextRound = useCallback(() => {
        setTranscript('');
        setFakeTranscript('');
        // Now, before the next render, so the fake transcriber's next poll
        // can't carry the last round's words into this one.
        fakeTranscriptRef.current = '';
        setHinted(new Set());
        setFurthest(0);
        listener.current?.restart();

        if (round < ROUNDS) {
            setRound(round + 1);
        } else if (index < units.length - 1) {
            setIndex(index + 1);
            setRound(1);
        } else {
            setFinished(true);
            listener.current?.stop();
            listener.current = null;
            setListening(false);
        }
    }, [round, index, units.length]);

    useEffect(() => {
        if (!roundDone || finished) {
            return;
        }

        const timer = window.setTimeout(nextRound, ROUND_DONE_MS);

        return () => window.clearTimeout(timer);
    }, [roundDone, finished, nextRound]);

    const hint = useCallback(() => {
        if (reached < list.length) {
            setHinted((previous) => new Set(previous).add(reached));
        }
    }, [reached, list.length]);

    const startListening = useCallback(() => {
        if (listener.current) {
            return;
        }

        const current = new LearnListener({
            onTranscript: setTranscript,
            onLevel: setLevel,
            onProblem: setProblem,
            fakeTranscript: () => fakeTranscriptRef.current,
        });
        listener.current = current;
        setListening(true);
        setProblem(null);
        void current.start();
    }, []);

    useEffect(() => () => listener.current?.stop(), []);

    useEffect(() => {
        const onKeyDown = (event: KeyboardEvent) => {
            const element = event.target as HTMLElement;

            if (
                finished ||
                event.repeat ||
                event.metaKey ||
                event.ctrlKey ||
                event.altKey ||
                element.closest(USES_KEYS)
            ) {
                return;
            }

            if (event.code === 'Space') {
                event.preventDefault();

                if (listening) {
                    nextRound();
                } else {
                    startListening();
                }
            } else if (event.key.toLowerCase() === 'h') {
                hint();
            }
        };

        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, [finished, listening, nextRound, startListening, hint]);

    const reciteLink = recite({ query: { units: unit_ids, start: 1 } });
    const noun = is_scripture
        ? unit_ids.length === 1
            ? 'verse'
            : 'verses'
        : unit_ids.length === 1
          ? 'card'
          : 'cards';

    return (
        <>
            <Head title={`Learn ${title}`} />

            <FocusBar
                back={back}
                progress={
                    !finished &&
                    unit && (
                        <StepDots
                            current={round - 1}
                            total={ROUNDS}
                            noun="Round"
                            pencil
                        />
                    )
                }
                detail={
                    units.length > 1 && !finished
                        ? `${is_scripture ? 'Verse' : 'Card'} ${index + 1} of ${units.length}`
                        : 'Not graded'
                }
            />

            <div className="w-full space-y-5 p-4 sm:p-6 sm:pt-10">
                <h1 className="sr-only">
                    Learn {withTranslation(title, translation)}
                    {!is_scripture && `, from ${source}`}
                </h1>

                {!text_available || !unit ? (
                    <p role="alert" className="text-destructive-foreground">
                        The text couldn’t be loaded. Go back and try again in a
                        moment.
                    </p>
                ) : finished ? (
                    <Finished
                        noun={noun}
                        href={reciteLink.url}
                        backUrl={back.url}
                    />
                ) : (
                    <>
                        <p aria-live="polite" className="sr-only">
                            Round {round} of {ROUNDS}
                        </p>

                        <IndexCard
                            reference={withTranslation(unit.label, translation)}
                            prompt={unit.prompt ?? undefined}
                        >
                            <p className="min-h-[5.4rem]" aria-live="off">
                                {list.map((word, at) => (
                                    <WordAt
                                        key={`${round}-${at}`}
                                        word={word}
                                        shown={shown[at]}
                                        inked={at < reached}
                                        waiting={listening}
                                        hinted={hinted.has(at)}
                                    />
                                ))}
                            </p>
                        </IndexCard>

                        <p className="text-center text-sm text-muted-foreground">
                            {ROUND_HELP[round]}
                        </p>

                        {problem && (
                            <p
                                role="status"
                                className="text-sm text-grade-hard"
                            >
                                {problem}
                            </p>
                        )}

                        <div className="sticky bottom-0 flex flex-wrap items-center gap-3 bg-background py-3">
                            {listening ? (
                                <>
                                    <Button
                                        type="button"
                                        size="lg"
                                        onMouseDown={(event) =>
                                            event.preventDefault()
                                        }
                                        onClick={nextRound}
                                    >
                                        <ArrowRight />
                                        {round < ROUNDS ||
                                        index < units.length - 1
                                            ? 'Next round'
                                            : 'Finish'}
                                    </Button>
                                    <Button
                                        type="button"
                                        size="lg"
                                        variant="outline"
                                        onMouseDown={(event) =>
                                            event.preventDefault()
                                        }
                                        onClick={hint}
                                    >
                                        Next word
                                    </Button>
                                    <span className="flex items-center gap-2 text-sm text-muted-foreground">
                                        <LevelMeter level={level} />
                                        Listening
                                    </span>
                                </>
                            ) : (
                                <Button
                                    type="button"
                                    size="lg"
                                    onClick={startListening}
                                >
                                    <Mic />
                                    Start
                                </Button>
                            )}
                            <Button asChild variant="ghost" size="lg">
                                <Link href={reciteLink.url}>
                                    Skip to reciting
                                </Link>
                            </Button>
                        </div>

                        <KeyHints
                            hints={
                                listening
                                    ? [
                                          [
                                              'Space',
                                              round < ROUNDS ||
                                              index < units.length - 1
                                                  ? 'next round'
                                                  : 'finish',
                                          ],
                                          ['H', 'show the next word'],
                                      ]
                                    : [['Space', 'start']]
                            }
                        />

                        {fakeServices.includes('whisper') && listening && (
                            <div className="grid gap-2 rounded-lg border border-dashed p-4">
                                <Label htmlFor="fake-transcript">
                                    What the fake transcriber hears
                                </Label>
                                <Textarea
                                    id="fake-transcript"
                                    value={fakeTranscript}
                                    onChange={(event) =>
                                        setFakeTranscript(event.target.value)
                                    }
                                    placeholder="Type what you’d say. Development only, until there’s a Whisper key."
                                />
                            </div>
                        )}

                        <Deferred
                            data="memory_aids"
                            fallback={
                                <p className="text-center text-sm text-muted-foreground">
                                    Writing a memory aid…
                                </p>
                            }
                        >
                            <MemoryAid
                                key={unit.id}
                                aid={memory_aids?.[unit.id] ?? null}
                                stuck={hinted.size >= HINTS_BEFORE_AID}
                            />
                        </Deferred>
                    </>
                )}

                {is_esv && <EsvNotice />}
            </div>
        </>
    );
}

function WordAt({
    word,
    shown,
    inked,
    waiting,
    hinted,
}: {
    word: string;
    shown: Shown;
    inked: boolean;
    /** Listening, so words not yet said are pale until they're inked. */
    waiting: boolean;
    hinted: boolean;
}) {
    const pale = waiting ? 'text-muted-foreground' : 'text-foreground';

    if (inked) {
        return (
            <>
                <span
                    className={cn(
                        'text-foreground motion-safe:animate-in motion-safe:fade-in',
                        hinted && 'bg-hint text-hint-foreground',
                    )}
                >
                    {word}
                </span>{' '}
            </>
        );
    }

    switch (shown) {
        case 'word':
            return (
                <>
                    <span className={pale}>{word}</span>{' '}
                </>
            );
        case 'initial':
            return (
                <>
                    <span className={pale}>{initial(word)}</span>{' '}
                </>
            );
        case 'blank':
            return (
                <>
                    <span
                        className="inline-block border-b-2 border-muted-foreground/40 align-baseline"
                        style={{
                            width: `${Math.max(2, core(word).length)}ch`,
                        }}
                    >
                        <span className="sr-only">blank</span>
                    </span>{' '}
                </>
            );
        case 'gone':
            return null;
    }
}

// Folded into one line so it doesn't outweigh the exercise. It opens by
// itself once you've needed a couple of hints on the same verse.
function MemoryAid({ aid, stuck }: { aid: Aid | null; stuck: boolean }) {
    const [open, setOpen] = useState(false);
    const [opened, setOpened] = useState(false);

    if (stuck && !opened) {
        setOpened(true);
        setOpen(true);
    }

    if (!aid) {
        return null;
    }

    return (
        <Collapsible
            open={open}
            onOpenChange={setOpen}
            className="rounded-lg border bg-card"
        >
            <CollapsibleTrigger className="flex w-full items-center justify-between gap-3 rounded-lg px-4 py-3 text-left text-sm font-medium hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none">
                <span>
                    Stuck? See the memory aid
                    <span className="ml-2 font-normal text-muted-foreground">
                        Written by Claude for this text
                    </span>
                </span>
                <ChevronDown
                    aria-hidden="true"
                    className={cn(
                        'size-4 shrink-0 text-muted-foreground motion-safe:transition-transform',
                        open && 'rotate-180',
                    )}
                />
            </CollapsibleTrigger>
            <CollapsibleContent className="space-y-4 px-4 pb-4">
                {aid.shape && (
                    <div>
                        <h2 className="text-sm font-semibold">Its shape</h2>
                        <p>{aid.shape}</p>
                    </div>
                )}
                {aid.picture && (
                    <div>
                        <h2 className="text-sm font-semibold">Picture it</h2>
                        <p>{aid.picture}</p>
                    </div>
                )}
                {aid.watch.length > 0 && (
                    <div>
                        <h2 className="text-sm font-semibold">Watch for</h2>
                        <ul className="mt-1 space-y-1">
                            {aid.watch.map((item, at) => (
                                <li key={at}>
                                    <span className="font-scripture">
                                        “{item.words}”
                                    </span>{' '}
                                    <span className="text-muted-foreground">
                                        {item.tip}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
            </CollapsibleContent>
        </Collapsible>
    );
}

function Finished({
    noun,
    href,
    backUrl,
}: {
    noun: string;
    href: string;
    backUrl: string;
}) {
    return (
        <div className="space-y-4 rounded-lg border bg-card p-6">
            <p className="font-semibold">
                You’ve said it from memory. Now recite it for real.
            </p>
            <p className="text-sm text-muted-foreground">
                Your first recitation is graded and puts the {noun} on your
                review schedule.
            </p>
            <div className="flex flex-wrap gap-3">
                <Button asChild size="lg">
                    <Link href={href}>
                        <Mic />
                        Recite it for real
                    </Link>
                </Button>
                <Button asChild size="lg" variant="outline">
                    <Link href={backUrl}>Not now</Link>
                </Button>
            </div>
        </div>
    );
}

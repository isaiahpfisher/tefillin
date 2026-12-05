import { Head, router, usePage } from '@inertiajs/react';
import { ArrowRight, Mic, Square } from 'lucide-react';
import {
    useEffect,
    useMemo,
    useRef,
    useState,
    useSyncExternalStore,
} from 'react';
import { EsvNotice } from '@/components/esv-notice';
import { FocusBar, KeyHints, StepDots } from '@/components/focus-bar';
import { IndexCard } from '@/components/index-card';
import { LevelMeter } from '@/components/level-meter';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useLeaveWarning } from '@/hooks/use-leave-warning';
import { RecitationRun, initialRecitationState } from '@/lib/recitation-run';
import type { RecitationPreferences } from '@/lib/recitation-run';
import { cn, withTranslation } from '@/lib/utils';
import { show } from '@/routes/recitations';

type Props = {
    title: string;
    /** Prompts to answer one at a time. Empty to recite straight through. */
    cards: (string | null)[];
    source: string;
    /** How many verses or cards. */
    count: number;
    is_scripture: boolean;
    unit_ids: number[];
    back: { label: string; url: string };
    is_esv: boolean;
    translation: string | null;
    threshold: number;
    /** How it will be graded, such as "Word for word, Standard". */
    grading: string;
    usage: { exhausted: boolean };
    preferences: RecitationPreferences;
    autostart: boolean;
};

// Space and H are shortcuts only when nothing else would use them.
const USES_KEYS =
    'button, a, input, textarea, select, [role="menu"], [role="dialog"]';

const subscribeToOnline = (callback: () => void) => {
    window.addEventListener('online', callback);
    window.addEventListener('offline', callback);

    return () => {
        window.removeEventListener('online', callback);
        window.removeEventListener('offline', callback);
    };
};

export default function Recite({
    title,
    cards,
    source,
    unit_ids,
    back,
    is_esv,
    translation,
    threshold,
    grading,
    usage,
    preferences,
    autostart,
}: Props) {
    const { fakeServices } = usePage().props;
    const [state, setState] = useState(initialRecitationState);
    const [fakeTranscript, setFakeTranscript] = useState('');
    const fakeTranscriptRef = useRef('');
    const run = useRef<RecitationRun | null>(null);
    // Starting over makes a new run. Only the first one starts by itself.
    const [attempt, setAttempt] = useState(0);
    const end = useRef<HTMLSpanElement>(null);
    const ids = unit_ids.join(',');
    const target = useMemo(
        () => ({ unit_ids: ids.split(',').map(Number) }),
        [ids],
    );
    const online = useSyncExternalStore(
        subscribeToOnline,
        () => navigator.onLine,
        () => true,
    );

    useEffect(() => {
        fakeTranscriptRef.current = fakeTranscript;
    }, [fakeTranscript]);

    const { phase, card } = state;
    const listening = phase === 'listening';
    const hasCards = cards.length > 0;
    const several = cards.length > 1;
    const isLast = !several || card === cards.length - 1;
    const allowLeaving = useLeaveWarning(
        ['listening', 'interrupted', 'submitting', 'failed'].includes(phase),
        several
            ? 'Leave this recitation? None of your answers will be graded.'
            : 'Leave this recitation? It won’t be graded, and your recording will be lost.',
    );

    useEffect(() => {
        const current = new RecitationRun({
            target,
            // One card is like any other recitation.
            cards: several ? cards.length : 0,
            preferences,
            onChange: setState,
            onFinished: (id) => {
                allowLeaving();
                router.visit(show(id));
            },
            fakeTranscript: () => fakeTranscriptRef.current,
            clearFakeTranscript: () => {
                fakeTranscriptRef.current = '';
                setFakeTranscript('');
            },
        });

        run.current = current;

        // Deferred so React's development double-mount doesn't start twice.
        const timer =
            autostart && attempt === 0
                ? window.setTimeout(() => void current.start(), 0)
                : undefined;

        return () => {
            window.clearTimeout(timer);
            current.dispose();
        };
    }, [
        target,
        cards.length,
        several,
        preferences,
        autostart,
        attempt,
        allowLeaving,
    ]);

    // Keep the newest words in view on a long passage.
    useEffect(() => {
        if (listening) {
            end.current?.scrollIntoView({ block: 'nearest' });
        }
    }, [listening, state.heard]);

    const startOver = () => {
        setState(initialRecitationState);
        setAttempt((count) => count + 1);
    };

    const exhausted = usage.exhausted || state.exhausted;
    const canStart = phase === 'ready' && online && !exhausted;

    useEffect(() => {
        const onKeyDown = (event: KeyboardEvent) => {
            const element = event.target as HTMLElement;

            if (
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

                if (run.current && listening) {
                    run.current.next();
                } else if (run.current && canStart) {
                    void run.current.start();
                }
            } else if (event.key.toLowerCase() === 'h' && listening) {
                void run.current?.hint();
            }
        };

        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, [canStart, listening]);

    return (
        <>
            <Head title={`Recite ${title}`} />

            <FocusBar
                back={back}
                progress={
                    several && (
                        <StepDots
                            current={card}
                            total={cards.length}
                            noun="Card"
                        />
                    )
                }
                detail={
                    <>
                        {grading}
                        <span className="hidden sm:inline">
                            {' '}
                            · {state.settings?.threshold ?? threshold}% to pass
                        </span>
                    </>
                }
            />

            <div className="w-full space-y-5 p-4 sm:p-6 sm:pt-10">
                <h1 className="sr-only">
                    Recite{' '}
                    {withTranslation(hasCards ? source : title, translation)}
                </h1>

                <IndexCard
                    reference={
                        hasCards ? source : withTranslation(title, translation)
                    }
                    prompt={
                        hasCards && (
                            // Read out when the card changes.
                            <p aria-live="polite">
                                {cards[card] ?? `Card ${card + 1}`}
                            </p>
                        )
                    }
                >
                    {/* The ruled lines only ever hold words that were said. */}
                    <div className="min-h-[8.1rem]">
                        {state.heard.trim() !== '' && (
                            <>
                                <span>{state.heard}</span>
                                {listening && (
                                    <span
                                        aria-hidden="true"
                                        className="ml-1 inline-block h-[1em] w-0.5 translate-y-[0.15em] bg-primary motion-safe:animate-pulse"
                                    />
                                )}
                                <span ref={end} className="scroll-mb-40" />
                            </>
                        )}
                    </div>
                </IndexCard>

                {listening && preferences.live_feedback && (
                    <LiveProgress
                        progress={state.progress}
                        paused={state.livePaused}
                    />
                )}

                {(phase === 'ready' || listening) &&
                    state.heard.trim() === '' && (
                        <p className="text-center text-sm text-muted-foreground">
                            {cardStatus(listening, preferences.live_feedback)}
                        </p>
                    )}

                {state.hints.length > 0 && (
                    <p className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                        {state.hints.length === 1 ? 'Hint:' : 'Hints:'}
                        {state.hints.map((word, index) => (
                            <span
                                key={index}
                                className="bg-hint px-1 font-scripture text-lg text-hint-foreground"
                            >
                                {word}
                            </span>
                        ))}
                    </p>
                )}

                {state.stalled && (
                    <div
                        role="status"
                        className="flex flex-wrap items-center justify-between gap-3 rounded-lg border bg-card p-4"
                    >
                        <p className="font-semibold">Still going?</p>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => run.current?.keepGoing()}
                        >
                            Keep going
                        </Button>
                    </div>
                )}

                {state.error && (
                    <p role="alert" className="text-destructive-foreground">
                        {state.error}
                    </p>
                )}

                <div className="sticky bottom-0 flex flex-wrap items-center gap-3 bg-background py-3">
                    {listening && (
                        <>
                            <Button
                                type="button"
                                size="lg"
                                onClick={() => run.current?.next()}
                            >
                                {isLast ? <Square /> : <ArrowRight />}
                                {nextLabel(several, isLast)}
                            </Button>
                            <Button
                                type="button"
                                size="lg"
                                variant="outline"
                                aria-busy={state.hinting}
                                // A click doesn't take focus, so the space
                                // bar still ends the recitation.
                                onMouseDown={(event) => event.preventDefault()}
                                onClick={() => void run.current?.hint()}
                            >
                                {state.hinting && <Spinner />}
                                Hint
                            </Button>
                            {several && (
                                <Button
                                    type="button"
                                    size="lg"
                                    variant="ghost"
                                    onMouseDown={(event) =>
                                        event.preventDefault()
                                    }
                                    onClick={() => run.current?.skipCard()}
                                >
                                    I don’t know
                                </Button>
                            )}
                            <span
                                role="status"
                                className="flex items-center gap-2 text-sm text-muted-foreground"
                            >
                                <span className="size-2 rounded-full bg-word-wrong motion-safe:animate-pulse" />
                                <span className="sr-only">Recording</span>
                                <LevelMeter level={state.level} />
                                <span className="tabular-nums">
                                    {formatTime(state.elapsedSeconds)}
                                </span>
                                {state.livePaused && (
                                    <span>
                                        Live feedback is paused.{' '}
                                        {isLast
                                            ? 'End the recitation when you’re done.'
                                            : 'Go to the next card when you’re done.'}
                                    </span>
                                )}
                            </span>
                        </>
                    )}

                    {(phase === 'ready' || phase === 'starting') && (
                        <Button
                            type="button"
                            size="lg"
                            disabled={!canStart}
                            onClick={() => void run.current?.start()}
                        >
                            {phase === 'starting' ? <Spinner /> : <Mic />}
                            Start
                        </Button>
                    )}

                    {phase === 'submitting' && (
                        <p
                            role="status"
                            className="flex items-center gap-2 text-muted-foreground"
                        >
                            <Spinner />
                            Reading it over, word by word…
                        </p>
                    )}

                    {phase === 'interrupted' && (
                        <Button type="button" size="lg" onClick={startOver}>
                            Start over
                        </Button>
                    )}

                    {phase === 'interrupted' && (
                        <Button
                            type="button"
                            size="lg"
                            variant="outline"
                            onClick={() => run.current?.submitInterrupted()}
                        >
                            Grade what I said
                        </Button>
                    )}

                    {phase === 'failed' && state.canRetry && (
                        <Button
                            type="button"
                            size="lg"
                            onClick={() => run.current?.retry()}
                        >
                            Try again
                        </Button>
                    )}

                    {phase === 'failed' && (
                        <Button
                            type="button"
                            size="lg"
                            variant={state.canRetry ? 'outline' : 'default'}
                            onClick={startOver}
                        >
                            Start over
                        </Button>
                    )}
                </div>

                {(!online || exhausted) && (
                    <p
                        role="status"
                        className="text-sm text-destructive-foreground"
                    >
                        {!online && 'No connection. '}
                        {exhausted &&
                            'You’ve used today’s transcription allowance. It resets at 4:00 AM.'}
                    </p>
                )}

                {online && !exhausted && phase === 'ready' && (
                    <div className="space-y-2">
                        <KeyHints hints={[['Space', 'start']]} />
                        <p className="text-center text-sm text-muted-foreground">
                            {several
                                ? 'Answer each card from memory, one at a time. '
                                : 'Recite from memory. '}
                            Old or modern English, a restart, or a word that
                            sounds the same won’t count against you.
                        </p>
                    </div>
                )}

                {listening && (
                    <div className="space-y-2">
                        <KeyHints
                            hints={[
                                ['Space', isLast ? 'done' : 'next card'],
                                ['H', 'next word'],
                            ]}
                        />
                        <p className="text-center text-sm text-muted-foreground">
                            Each hinted word takes a little off the score.
                            {hasCards &&
                                ' It’s fine to read the question aloud first.'}
                        </p>
                    </div>
                )}

                {listening && several && card > 0 && (
                    <div className="flex flex-wrap items-center gap-x-3 gap-y-2 text-sm text-muted-foreground">
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onMouseDown={(event) => event.preventDefault()}
                            onClick={() => run.current?.stopEarly()}
                        >
                            Stop after card {card}
                        </Button>
                        Only the cards before this one are graded.
                    </div>
                )}

                {fakeServices.includes('whisper') && (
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

                {/* Hints show words of the text. */}
                {is_esv && <EsvNotice />}
            </div>
        </>
    );
}

// How far through the text, as it's followed live. It shows nothing of the
// text itself (§6.3).
function LiveProgress({
    progress,
    paused,
}: {
    progress: number;
    paused: boolean;
}) {
    const percent = Math.round(progress * 100);

    return (
        <div
            role="progressbar"
            aria-label="How far through"
            aria-valuemin={0}
            aria-valuemax={100}
            aria-valuenow={percent}
            className={cn(
                'h-1 overflow-hidden rounded-sm bg-muted',
                paused && 'opacity-50',
            )}
        >
            <div
                className="h-full bg-primary motion-safe:transition-[width] motion-safe:duration-500"
                style={{ width: `${percent}%` }}
            />
        </div>
    );
}

function nextLabel(several: boolean, isLast: boolean) {
    if (!isLast) {
        return 'Next card';
    }

    return several ? 'Finish' : 'End recitation';
}

// Said under the card, so the ruled lines only ever hold real words.
function cardStatus(listening: boolean, liveFeedback: boolean) {
    if (!liveFeedback) {
        return listening
            ? 'Recording. You’ll see your marks when you finish.'
            : 'You’ll see your marks when you finish.';
    }

    return listening
        ? 'Listening…'
        : 'Your words will appear on the card as you recite.';
}

function formatTime(seconds: number) {
    const minutes = Math.floor(seconds / 60);

    return `${minutes}:${String(seconds % 60).padStart(2, '0')}`;
}

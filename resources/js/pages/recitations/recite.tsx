import { Head, router, usePage } from '@inertiajs/react';
import { ArrowRight, Mic, Square } from 'lucide-react';
import { useEffect, useRef, useState, useSyncExternalStore } from 'react';
import { EsvNotice } from '@/components/esv-notice';
import { IndexCard } from '@/components/index-card';
import { strictnessLabels } from '@/components/meaning-note';
import { LiveWords } from '@/components/recitation-words';
import { LiveKey } from '@/components/result-feedback';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useLeaveWarning } from '@/hooks/use-leave-warning';
import { RecitationRun, initialRecitationState } from '@/lib/recitation-run';
import type {
    RecitationPreferences,
    RecitationTarget,
} from '@/lib/recitation-run';
import { withTranslation } from '@/lib/utils';
import { show } from '@/routes/recitations';

type Props = {
    title: string;
    /** Prompts to answer one at a time. Empty to recite straight through. */
    cards: (string | null)[];
    source: string;
    target: RecitationTarget;
    is_esv: boolean;
    translation: string | null;
    strictness: string;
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
    target,
    is_esv,
    translation,
    strictness,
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
    // Meaning mode can be switched for this session only (§5.3).
    const [checkMeaning, setCheckMeaning] = useState(strictness === 'meaning');
    const strictnessOverride = useRef<string | undefined>(undefined);
    const online = useSyncExternalStore(
        subscribeToOnline,
        () => navigator.onLine,
        () => true,
    );

    useEffect(() => {
        fakeTranscriptRef.current = fakeTranscript;
    }, [fakeTranscript]);

    useEffect(() => {
        if (checkMeaning === (strictness === 'meaning')) {
            strictnessOverride.current = undefined;
        } else {
            strictnessOverride.current = checkMeaning ? 'meaning' : 'standard';
        }
    }, [checkMeaning, strictness]);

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
    }, [listening, state.judgments]);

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
                    void run.current.start(strictnessOverride.current);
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

            <div className="w-full space-y-5 p-4 sm:p-6">
                <h1 className="sr-only">Recite {title}</h1>

                {several && <CardProgress card={card} total={cards.length} />}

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
                    footer={
                        state.settings && (
                            <span>
                                <span>
                                    {strictnessLabels[
                                        state.settings.strictness
                                    ] ?? state.settings.strictness}
                                </span>{' '}
                                · {state.settings.threshold}% to pass
                            </span>
                        )
                    }
                >
                    <div className="min-h-[8.1rem]">
                        {state.judgments.length > 0 ? (
                            <>
                                <LiveWords judgments={state.judgments} />
                                <span ref={end} className="scroll-mb-40" />
                            </>
                        ) : (
                            <span className="text-muted-foreground">
                                {emptyCardText(
                                    listening,
                                    preferences.live_feedback,
                                )}
                            </span>
                        )}
                    </div>
                </IndexCard>

                {state.judgments.length > 0 && <LiveKey />}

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
                            onClick={() =>
                                void run.current?.start(
                                    strictnessOverride.current,
                                )
                            }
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
                            Checking every word…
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

                {phase === 'ready' && (
                    <div className="flex items-start gap-3 text-sm">
                        <Checkbox
                            id="check-meaning"
                            checked={checkMeaning}
                            onCheckedChange={(checked) =>
                                setCheckMeaning(checked === true)
                            }
                            className="mt-0.5"
                        />
                        <Label
                            htmlFor="check-meaning"
                            className="block leading-snug font-normal"
                        >
                            <span className="font-medium">Check meaning</span>
                            <span className="block text-muted-foreground">
                                {checkMeaning
                                    ? 'Your own words pass if every part keeps its meaning.'
                                    : 'Graded word for word.'}{' '}
                                For this recitation only; change the default in
                                practice settings.
                            </span>
                        </Label>
                    </div>
                )}

                <p className="text-sm text-muted-foreground">
                    {!online && 'No connection. '}
                    {exhausted &&
                        'You’ve used today’s transcription allowance. It resets at 4:00 AM. '}
                    {online &&
                        !exhausted &&
                        phase === 'ready' &&
                        (several
                            ? 'Press Start or the space bar, then answer each card from memory, one at a time.'
                            : 'Press Start or the space bar, then recite from memory.')}
                    {listening &&
                        `Press the space bar ${isLast ? 'to end' : 'for the next card'}, or H for a hint. A hinted word counts as missed.`}
                    {listening &&
                        hasCards &&
                        ' It’s fine to read the question aloud first.'}
                </p>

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

                {is_esv && <EsvNotice />}
            </div>
        </>
    );
}

function nextLabel(several: boolean, isLast: boolean) {
    if (!isLast) {
        return 'Next card';
    }

    return several ? 'Finish' : 'End recitation';
}

function CardProgress({ card, total }: { card: number; total: number }) {
    return (
        <div className="space-y-1.5">
            <p className="font-semibold tabular-nums">
                Card {card + 1} of {total}
            </p>
            <div
                role="progressbar"
                aria-label="Cards answered"
                aria-valuemin={0}
                aria-valuemax={total}
                aria-valuenow={card}
                className="h-1.5 overflow-hidden rounded-sm border bg-muted"
            >
                <div
                    className="h-full bg-primary motion-safe:transition-[width]"
                    style={{ width: `${(card / total) * 100}%` }}
                />
            </div>
        </div>
    );
}

function emptyCardText(listening: boolean, liveFeedback: boolean) {
    if (!liveFeedback) {
        return listening
            ? 'Recording. You’ll see your marks when you finish.'
            : 'You’ll see your marks when you finish.';
    }

    return listening
        ? 'Listening…'
        : 'Your words will appear here as you recite.';
}

function formatTime(seconds: number) {
    const minutes = Math.floor(seconds / 60);

    return `${minutes}:${String(seconds % 60).padStart(2, '0')}`;
}

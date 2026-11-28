import { Head, router, usePage } from '@inertiajs/react';
import { Mic, Square } from 'lucide-react';
import { useEffect, useRef, useState, useSyncExternalStore } from 'react';
import { EsvNotice } from '@/components/esv-notice';
import { IndexCard } from '@/components/index-card';
import { strictnessLabels } from '@/components/meaning-note';
import { LiveWords } from '@/components/recitation-words';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { RecitationRun, initialRecitationState } from '@/lib/recitation-run';
import type {
    RecitationPreferences,
    RecitationTarget,
} from '@/lib/recitation-run';
import { index as library } from '@/routes/library';
import { show } from '@/routes/recitations';

type Props = {
    title: string;
    prompts: string[];
    target: RecitationTarget;
    is_esv: boolean;
    translation: string | null;
    strictness: string;
    usage: { exhausted: boolean };
    preferences: RecitationPreferences;
    autostart: boolean;
};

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
    prompts,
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

    useEffect(() => {
        const current = new RecitationRun({
            target,
            preferences,
            onChange: setState,
            onFinished: (id) => router.visit(show(id)),
            fakeTranscript: () => fakeTranscriptRef.current,
        });

        run.current = current;

        // Deferred so React's development double-mount doesn't start twice.
        const timer = autostart
            ? window.setTimeout(() => void current.start(), 0)
            : undefined;

        return () => {
            window.clearTimeout(timer);
            current.dispose();
        };
    }, [target, preferences, autostart]);

    const { phase } = state;
    const listening = phase === 'listening';
    const exhausted = usage.exhausted || state.exhausted;
    const canStart = phase === 'ready' && online && !exhausted;

    useEffect(() => {
        const onKeyDown = (event: KeyboardEvent) => {
            const element = event.target as HTMLElement;

            if (
                event.repeat ||
                element.closest('button, a, input, textarea, select')
            ) {
                return;
            }

            if (event.code === 'Space') {
                event.preventDefault();

                if (run.current && listening) {
                    run.current.end();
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
                <IndexCard
                    reference={
                        translation ? `${title} · ${translation}` : title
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
                            <LiveWords judgments={state.judgments} />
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

                {prompts.length > 0 && (
                    <ol className="list-inside list-decimal space-y-1 rounded-lg border bg-card p-4 text-sm">
                        {prompts.map((prompt, index) => (
                            <li key={index}>{prompt}</li>
                        ))}
                    </ol>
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

                <div className="flex flex-wrap items-center gap-3">
                    {listening && (
                        <>
                            <Button
                                type="button"
                                size="lg"
                                onClick={() => run.current?.end()}
                            >
                                <Square />
                                End recitation
                            </Button>
                            <Button
                                type="button"
                                size="lg"
                                variant="outline"
                                onClick={() => void run.current?.hint()}
                            >
                                Hint
                            </Button>
                            <span
                                role="status"
                                className="flex items-center gap-2 text-sm text-muted-foreground"
                            >
                                <span className="size-2 rounded-full bg-word-wrong motion-safe:animate-pulse" />
                                <span className="tabular-nums">
                                    {formatTime(state.elapsedSeconds)}
                                </span>
                                {state.livePaused && (
                                    <span>Live feedback is paused</span>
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

                    {phase === 'failed' && (
                        <Button
                            type="button"
                            size="lg"
                            onClick={() => run.current?.retry()}
                        >
                            Try again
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
                        'Press Start or the space bar, then recite from memory.'}
                    {listening &&
                        'Press the space bar to end, or H for a hint. A hinted word counts as missed.'}
                </p>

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

Recite.layout = {
    breadcrumbs: [{ title: 'Library', href: library() }],
};

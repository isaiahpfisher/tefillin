import { Action, ActionPanel, Color, Detail, Icon, Keyboard, useNavigation } from "@raycast/api";
import { usePromise } from "@raycast/utils";
import { useEffect, useRef, useState } from "react";
import { load, webUrl } from "../lib/api";
import { unitsQuery } from "../lib/labels";
import { bar, clock, ESV_NOTICE, GRADE_NAMES, md, resultsMarkdown } from "../lib/markdown";
import { initialRecitationState, RecitationRun, type RecitationState } from "../lib/recitation-run";
import type { RecitePlan, Results } from "../lib/types";

type Props = { unitIds: number[]; onFinished: () => void };

/**
 * One recitation, from listening to results. It starts as soon as it opens:
 * choosing Recite is the start. Leaving discards it, ungraded (§5.9).
 */
export function ReciteView({ unitIds, onFinished }: Props) {
    const { data: plan, error } = usePromise(
        (ids: number[]) => load<RecitePlan>(`recitations/new?${unitsQuery(ids)}`),
        [unitIds],
    );
    // Starting over makes a new run.
    const [attempt, setAttempt] = useState(0);

    if (error) {
        return <Detail markdown={`# This can’t be recited\n\n${md(error.message)}`} />;
    }

    if (!plan) {
        return <Detail isLoading markdown="" />;
    }

    return <Session key={attempt} plan={plan} onAgain={() => setAttempt(attempt + 1)} onFinished={onFinished} />;
}

function Session({ plan, onAgain, onFinished }: { plan: RecitePlan; onAgain: () => void; onFinished: () => void }) {
    const [state, setState] = useState<RecitationState>(initialRecitationState);
    const run = useRef<RecitationRun | null>(null);
    const cards = plan.cards.length;

    useEffect(() => {
        const current = new RecitationRun({
            unitIds: plan.unit_ids,
            cards,
            preferences: plan.preferences,
            onChange: setState,
        });

        run.current = current;

        if (!plan.usage.exhausted) {
            void current.start();
        }

        return () => current.dispose();
    }, []);

    useEffect(() => {
        if (state.phase === "finished") {
            onFinished();
        }
    }, [state.phase]);

    if (state.phase === "finished" && state.results) {
        return <ResultsView results={state.results} onAgain={onAgain} />;
    }

    return (
        <Detail
            isLoading={state.phase === "starting" || state.phase === "submitting"}
            navigationTitle={cards > 0 ? `${plan.source} · Card ${state.card + 1} of ${cards}` : plan.title}
            markdown={reciteMarkdown(plan, state)}
            metadata={
                <Detail.Metadata>
                    <Detail.Metadata.Label title="Grading" text={plan.grading} />
                    <Detail.Metadata.Label title="Passing score" text={`${plan.threshold}%`} />
                    {state.device && <Detail.Metadata.Label title="Microphone" text={state.device} />}
                    {state.phase === "listening" && (
                        <Detail.Metadata.Label title="Time" text={clock(state.elapsedSeconds)} />
                    )}
                </Detail.Metadata>
            }
            actions={<SessionActions plan={plan} state={state} run={run.current} onAgain={onAgain} />}
        />
    );
}

function SessionActions({
    plan,
    state,
    run,
    onAgain,
}: {
    plan: RecitePlan;
    state: RecitationState;
    run: RecitationRun | null;
    onAgain: () => void;
}) {
    const cards = plan.cards.length;
    const startOver = <Action title="Start Again" icon={Icon.ArrowCounterClockwise} onAction={onAgain} />;

    switch (state.phase) {
        case "listening": {
            const last = cards === 0 || state.card === cards - 1;

            return (
                <ActionPanel>
                    <Action
                        title={cards > 0 && !last ? "Next Card" : "Finish and Grade"}
                        icon={cards > 0 && !last ? Icon.ArrowRight : Icon.Checkmark}
                        onAction={() => run?.next()}
                    />
                    {state.stalled && <Action title="Keep Going" icon={Icon.Play} onAction={() => run?.keepGoing()} />}
                    <Action
                        title="Show the Next Word"
                        icon={Icon.LightBulb}
                        shortcut={{ modifiers: ["cmd"], key: "h" }}
                        onAction={() => void run?.hint()}
                    />
                    {cards > 0 && (
                        <Action
                            title="I Don’t Know This One"
                            icon={Icon.QuestionMark}
                            onAction={() => run?.skipCard()}
                        />
                    )}
                    {cards > 0 && (run?.answered ?? 0) > 0 && (
                        <Action
                            title={`Stop and Grade the ${run?.answered === 1 ? "Card" : `${run?.answered} Cards`} Answered`}
                            icon={Icon.Stop}
                            onAction={() => run?.stopEarly()}
                        />
                    )}
                </ActionPanel>
            );
        }
        case "interrupted":
            return (
                <ActionPanel>
                    <Action
                        title="Grade What Was Recorded"
                        icon={Icon.Checkmark}
                        onAction={() => run?.submitInterrupted()}
                    />
                    {startOver}
                </ActionPanel>
            );
        case "failed":
            return (
                <ActionPanel>
                    {state.canRetry && (
                        <Action title="Try Again" icon={Icon.ArrowClockwise} onAction={() => run?.retry()} />
                    )}
                    {startOver}
                </ActionPanel>
            );
        case "ready":
            return state.error || plan.usage.exhausted ? (
                <ActionPanel>
                    {!plan.usage.exhausted && startOver}
                    <Action.OpenInBrowser title="Open Tefillin" url={webUrl("dashboard")} />
                </ActionPanel>
            ) : null;
        default:
            return null;
    }
}

/**
 * While reciting: the prompt, what's been heard, how far through, and the
 * microphone. Never the text, apart from hinted words (§1.4, §6.3).
 */
function reciteMarkdown(plan: RecitePlan, state: RecitationState): string {
    const cards = plan.cards.length;
    const lines: string[] = [];

    if (cards > 0) {
        lines.push(
            `# ${md(plan.cards[state.card] ?? plan.title)}`,
            `Card ${state.card + 1} of ${cards} · ${md(plan.source)}`,
        );
    } else {
        lines.push(`# ${md(plan.title)}`);
    }

    if (plan.usage.exhausted || state.exhausted) {
        lines.push(
            "**You’ve used today’s recitation time.** It starts again at 4 AM. You can still learn and review on the web.",
        );

        return lines.join("\n\n");
    }

    switch (state.phase) {
        case "ready":
        case "starting":
            lines.push(state.error ? `**${md(state.error)}**` : "_Getting the microphone ready…_");
            break;
        case "listening":
            lines.push(listening(plan, state));
            break;
        case "interrupted":
            lines.push(`**${md(state.error ?? "Recording stopped.")}**`, "Grade what was recorded, or start again.");
            break;
        case "submitting":
            lines.push("_Grading what you said…_");
            break;
        case "failed":
            lines.push(`**${md(state.error ?? "This couldn’t be graded.")}**`);
            break;
    }

    if (plan.is_esv) {
        lines.push("---", ESV_NOTICE);
    }

    return lines.join("\n\n");
}

function listening(plan: RecitePlan, state: RecitationState): string {
    const lines: string[] = [];
    const live = plan.preferences.live_feedback && !state.liveUnavailable;

    if (live) {
        lines.push(state.heard.trim() ? md(state.heard) : "_Start reciting. The words you say appear here._");
        lines.push(
            state.livePaused
                ? "`Live words are paused. Keep going: everything is still being recorded.`"
                : `\`${bar(state.progress)}\``,
        );
    } else {
        lines.push(
            plan.preferences.live_feedback
                ? "_Recording. Live words aren’t available, so press ↵ when you’ve finished._"
                : "_Recording. Live feedback is off in your settings, so press ↵ when you’ve finished._",
        );
    }

    if (state.hints.length > 0) {
        lines.push(`Hinted: ${state.hints.map((word) => `\`${word}\``).join(" ")}`);
    }

    lines.push(`🎙 \`${bar(state.level, 10)}\` ${clock(state.elapsedSeconds)}`);

    if (state.stalled) {
        lines.push("**Still there?** Keep reciting, press ⌘H for the next word, or ↵ to finish.");
    }

    if (state.error) {
        lines.push(`**${md(state.error)}**`);
    }

    return lines.join("\n\n");
}

function ResultsView({ results, onAgain }: { results: Results; onAgain: () => void }) {
    const { pop } = useNavigation();
    const passed = results.grade !== "again";

    return (
        <Detail
            navigationTitle={`${results.title} · ${Math.round(results.score)}%`}
            markdown={resultsMarkdown(results)}
            metadata={
                <Detail.Metadata>
                    <Detail.Metadata.Label title="Score" text={`${Math.round(results.score)}%`} />
                    <Detail.Metadata.TagList title="Grade">
                        <Detail.Metadata.TagList.Item
                            text={GRADE_NAMES[results.grade]}
                            color={passed ? Color.Green : Color.Red}
                        />
                    </Detail.Metadata.TagList>
                    <Detail.Metadata.Label title="Passing score" text={`${results.threshold}%`} />
                    <Detail.Metadata.Label title="Graded" text={results.grading.label} />
                    {results.units.length > 1 && (
                        <>
                            <Detail.Metadata.Separator />
                            {results.units.map((unit) => (
                                <Detail.Metadata.Label
                                    key={unit.attempt_id}
                                    title={unit.label}
                                    text={`${Math.round(unit.score)}% ${GRADE_NAMES[unit.grade]}`}
                                />
                            ))}
                        </>
                    )}
                </Detail.Metadata>
            }
            actions={
                <ActionPanel>
                    <Action title="Done" icon={Icon.Checkmark} onAction={pop} />
                    <Action
                        title="Recite It Again"
                        icon={Icon.ArrowCounterClockwise}
                        shortcut={{ modifiers: ["cmd", "shift"], key: "r" }}
                        onAction={onAgain}
                    />
                    <Action.OpenInBrowser
                        title="Open in Tefillin"
                        url={webUrl(`recitations/${results.id}`)}
                        shortcut={Keyboard.Shortcut.Common.Open}
                    />
                </ActionPanel>
            }
        />
    );
}

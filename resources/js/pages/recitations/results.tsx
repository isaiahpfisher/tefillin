import { Head, Link } from '@inertiajs/react';
import { EsvNotice } from '@/components/esv-notice';
import { GradeBadge } from '@/components/grade-badge';
import type { Grade } from '@/components/grade-badge';
import { IndexCard } from '@/components/index-card';
import {
    MeaningNote,
    MeaningStamp,
    gradedOnMeaning,
    passedClauses,
    passedOnMeaning,
    strictnessLabels,
} from '@/components/meaning-note';
import type { Meaning } from '@/components/meaning-note';
import { ResultWords } from '@/components/recitation-words';
import {
    Corrections,
    MarkKey,
    ScoreBar,
    WhatYouSaid,
} from '@/components/result-feedback';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/dates';
import { tally, toMarks } from '@/lib/marks';
import type { DiffWord, Mark } from '@/lib/marks';
import { cn, withTranslation } from '@/lib/utils';
import { dashboard } from '@/routes';
import { create as recite } from '@/routes/recitations';

type Attempt = {
    label: string | null;
    /** For a card, its question and where it's from. */
    prompt: string | null;
    source: string | null;
    accuracy: number;
    grade: Grade;
    errors: number;
    target_words: number;
    words: DiffWord[];
    next_due_on: string | null;
    strictness: string;
    threshold: number;
    meaning: Meaning | null;
};

type UnitAttempt = Attempt & { skipped: boolean; out_of_order: boolean };

type Target = { passage: number } | { units: number[] };

const verdicts: Record<Grade, string> = {
    easy: 'Every word right.',
    good: 'Nearly perfect.',
    hard: 'Passed, with a few mistakes.',
    again: 'Not there yet.',
};

// When the wording differed but the meaning set the grade.
const verdictsOnMeaning: Record<Grade, string> = {
    easy: 'Right, in your own words.',
    good: 'Most of the meaning was there.',
    hard: 'Passed, with parts left out.',
    again: 'Not there yet.',
};

export default function Results({
    is_esv,
    translation,
    passage,
    units,
    again,
    next,
    remaining,
    unanswered,
}: {
    is_esv: boolean;
    translation: string | null;
    passage: Attempt | null;
    units: UnitAttempt[];
    again: Target & { collection?: number };
    next: { title: string; query: Target } | null;
    remaining: number;
    unanswered: number;
}) {
    const overall = passage ?? (units.length === 1 ? units[0] : null);
    const several = units.length > 1;

    const actions = (
        <div className="flex flex-wrap items-center gap-3">
            {next && (
                <Button asChild>
                    <Link href={recite({ query: { ...next.query, start: 1 } })}>
                        Next: {next.title}
                    </Link>
                </Button>
            )}
            <Button asChild variant={next ? 'outline' : 'default'}>
                <Link href={recite({ query: again })}>Recite again</Link>
            </Button>
            <Button asChild variant={next ? 'ghost' : 'outline'}>
                <Link href={dashboard()}>Back to today</Link>
            </Button>
            {remaining > 0 && (
                <span className="text-sm text-muted-foreground">
                    {remaining} still due
                </span>
            )}
        </div>
    );

    return (
        <>
            <Head title="Results" />

            <div className="w-full space-y-6 p-4 sm:p-6">
                {overall ? (
                    <Verdict
                        attempt={overall}
                        // Added up from the cards, so they always agree.
                        marks={units.flatMap(marksOf)}
                        translation={translation}
                        showScore={passage !== null}
                    />
                ) : (
                    <section className="space-y-4 rounded-lg border bg-card p-4 sm:p-6">
                        <h1 className="font-display text-3xl text-balance sm:text-4xl">
                            {units.filter(passed).length} of {units.length}{' '}
                            passed.
                        </h1>
                        <MarkKey marks={units.flatMap(marksOf)} />
                    </section>
                )}

                {unanswered > 0 && (
                    <p className="text-muted-foreground">
                        You stopped early. The {unanswered}{' '}
                        {unanswered === 1 ? 'card' : 'cards'} you didn’t answer{' '}
                        {unanswered === 1 ? 'wasn’t' : 'weren’t'} graded, so{' '}
                        {unanswered === 1
                            ? 'its schedule hasn’t'
                            : 'their schedules haven’t'}{' '}
                        changed.
                    </p>
                )}

                {several && (
                    <>
                        {actions}
                        <Overview units={units} />
                    </>
                )}

                {units.map((unit, index) => (
                    <UnitCard
                        key={index}
                        id={cardId(index)}
                        unit={unit}
                        reference={
                            unit.prompt !== null && several
                                ? `Card ${index + 1} of ${units.length}`
                                : title(unit, translation)
                        }
                        summarize={several}
                    />
                ))}

                {actions}

                {is_esv && <EsvNotice />}
            </div>
        </>
    );
}

// How it went, at a glance: the verdict, the score against the pass line, when
// it's next due, and what each mark on the cards means.
function Verdict({
    attempt,
    marks,
    translation,
    showScore,
}: {
    attempt: Attempt;
    marks: Mark[];
    translation: string | null;
    showScore: boolean;
}) {
    const marked = marks.reduce((total, mark) => total + mark.errors, 0);

    return (
        <section className="space-y-4 rounded-lg border bg-card p-4 sm:p-6">
            <div className="flex items-start justify-between gap-4">
                <div>
                    <p className="font-reference text-sm text-muted-foreground">
                        {title(attempt, translation)}
                    </p>
                    <h1 className="mt-1 font-display text-3xl text-balance sm:text-4xl">
                        {verdict(attempt)}
                    </h1>
                </div>
                {showScore && (
                    <span
                        className={cn(
                            '-rotate-4 font-pencil text-4xl leading-none',
                            passed(attempt)
                                ? 'text-grade-easy'
                                : 'text-word-wrong',
                        )}
                    >
                        {score(attempt)}
                    </span>
                )}
            </div>

            <ScoreBar {...scoreBar(attempt)} passed={passed(attempt)} />

            <Summary attempt={attempt} />

            <MarkKey marks={marks} outOfOrder={attempt.errors - marked} />

            <MeaningNote meaning={attempt.meaning} words={attempt.words} />
        </section>
    );
}

// Every part on one line, linked to its card, so a long passage is easy to scan.
function Overview({ units }: { units: UnitAttempt[] }) {
    return (
        <section>
            <h2 className="mb-2 font-semibold">
                {units.some((unit) => unit.prompt !== null)
                    ? 'Card by card'
                    : 'Part by part'}
            </h2>
            <ol className="divide-y rounded-lg border bg-card">
                {units.map((unit, index) => (
                    <li key={index}>
                        <a
                            href={`#${cardId(index)}`}
                            className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-2.5 hover:bg-accent"
                        >
                            <span className="min-w-0 font-medium">
                                {unit.label ?? 'Your recitation'}
                            </span>
                            <span className="flex items-center gap-3 text-sm text-muted-foreground tabular-nums">
                                {status(unit)}
                                <GradeBadge grade={unit.grade} />
                            </span>
                        </a>
                    </li>
                ))}
            </ol>
        </section>
    );
}

function UnitCard({
    id,
    unit,
    reference,
    summarize,
}: {
    id: string;
    unit: UnitAttempt;
    reference: string;
    summarize: boolean;
}) {
    const marks = marksOf(unit);
    // The stamp and key already cover these.
    const explainMeaning =
        summarize &&
        !passedOnMeaning(unit.meaning) &&
        unit.meaning?.outcome !== 'not_checked';

    return (
        <div id={id} className="scroll-mt-4 space-y-2">
            {unit.out_of_order && (
                <p className="text-sm text-muted-foreground">
                    This part was recited out of order, which counts against the
                    passage only.
                </p>
            )}
            <IndexCard
                reference={reference}
                prompt={unit.prompt && <h2>{unit.prompt}</h2>}
                score={score(unit)}
                passed={passed(unit)}
                marked
                footer={
                    <div className="w-full space-y-3 font-sans text-base text-foreground">
                        <WhatYouSaid
                            words={unit.words}
                            reworded={passedClauses(unit.meaning)}
                        />
                        {summarize && <Summary attempt={unit} />}
                        {unit.skipped ? (
                            <p className="text-sm text-muted-foreground">
                                {unit.prompt === null
                                    ? 'You skipped this part.'
                                    : 'You didn’t answer this card.'}
                            </p>
                        ) : (
                            <Corrections marks={marks} />
                        )}
                    </div>
                }
            >
                <ResultWords marks={marks} />
            </IndexCard>
            {explainMeaning && (
                <MeaningNote meaning={unit.meaning} words={unit.words} />
            )}
        </div>
    );
}

function Summary({ attempt }: { attempt: Attempt }) {
    return (
        <p className="flex flex-wrap items-center gap-x-3 gap-y-2 font-reference text-sm text-muted-foreground">
            <GradeBadge grade={attempt.grade} />
            <MeaningStamp meaning={attempt.meaning} />
            <span>
                {attempt.next_due_on
                    ? `next due ${formatDate(attempt.next_due_on)}`
                    : 'not scheduled'}{' '}
                · {strictnessLabels[attempt.strictness] ?? attempt.strictness}
            </span>
        </p>
    );
}

// A pass on meaning didn't reach the score needed on words, so show the one it
// did reach.
function scoreBar({ accuracy, threshold, meaning }: Attempt) {
    return passedOnMeaning(meaning) &&
        meaning?.kept != null &&
        meaning.min_kept != null
        ? {
              score: meaning.kept,
              measure: 'of the meaning kept',
              threshold: meaning.min_kept,
          }
        : { score: accuracy, threshold };
}

function marksOf({ words, meaning }: Attempt) {
    return toMarks(words, passedClauses(meaning));
}

function cardId(index: number) {
    return `part-${index + 1}`;
}

function title({ label, prompt, source }: Attempt, translation: string | null) {
    // A card shows its question below this.
    const name = prompt !== null ? source : label;

    return withTranslation(name ?? 'Your recitation', translation);
}

function verdict(attempt: Attempt) {
    const { grade, errors, meaning } = attempt;

    if (meaning?.outcome === 'overturned') {
        return 'The meaning changed.';
    }

    if (errors === 0 || !gradedOnMeaning(meaning)) {
        return verdicts[grade];
    }

    return verdictsOnMeaning[grade];
}

function passed({ grade }: Attempt) {
    return grade !== 'again';
}

function status(unit: UnitAttempt) {
    const { skipped, out_of_order } = unit;

    if (skipped) {
        return 'Skipped';
    }

    // Rewording isn't a mistake.
    const { reworded } = tally(marksOf(unit));
    const errors = unit.errors - reworded;

    if (errors === 0 && reworded > 0) {
        return 'In your own words';
    }

    const mistakes =
        errors === 0
            ? 'No mistakes'
            : `${errors} ${errors === 1 ? 'mistake' : 'mistakes'}`;

    return out_of_order ? `${mistakes}, out of order` : mistakes;
}

function score({ target_words, errors }: Attempt) {
    return `${Math.max(target_words - errors, 0)}/${target_words}`;
}

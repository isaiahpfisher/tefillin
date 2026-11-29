import { CircleCheck } from 'lucide-react';
import type { DiffWord, Ranges } from '@/lib/marks';
import { cn } from '@/lib/utils';

export type MeaningClause = {
    start: number;
    end: number;
    status:
        | 'fine'
        | 'passed'
        | 'failed'
        | 'hinted'
        | 'low_overlap'
        | 'negation'
        | 'missing_name'
        | 'unscored';
    score: number | null;
    detail: string | null;
    /** Missing from attempts made before meaning set the grade. */
    complete?: boolean;
};

export type Meaning = {
    outcome:
        | 'not_needed'
        | 'passed'
        | 'raised'
        | 'incomplete'
        | 'rejected'
        | 'overturned'
        | 'unavailable'
        | 'not_checked';
    threshold: number;
    score: number | null;
    /** The share of the meaning that was said (%), if it set the grade. */
    kept?: number | null;
    /** The share that had to be said to pass (%). */
    min_kept?: number | null;
    model: string | null;
    clauses: MeaningClause[];
};

export const strictnessLabels: Record<string, string> = {
    standard: 'Standard',
    verbatim: 'Verbatim',
    meaning: 'Meaning',
};

/** Whether the words alone failed but the meaning carried the attempt. */
export function passedOnMeaning(meaning: Meaning | null | undefined) {
    return meaning?.outcome === 'passed';
}

/** Whether the grade came from the meaning rather than the words. */
export function gradedOnMeaning(meaning: Meaning | null | undefined) {
    return passedOnMeaning(meaning) || meaning?.outcome === 'raised';
}

/** A tag marking an attempt counted correct on its meaning (§5.3). */
export function MeaningStamp({
    meaning,
    className,
}: {
    meaning: Meaning | null | undefined;
    className?: string;
}) {
    if (!passedOnMeaning(meaning)) {
        return null;
    }

    return (
        <span
            className={cn(
                'inline-flex items-center gap-1 rounded-sm bg-grade-easy px-2 py-1 text-xs leading-none font-semibold text-background',
                className,
            )}
        >
            <CircleCheck className="size-3.5" aria-hidden />
            Passed on meaning
        </span>
    );
}

/**
 * The target index ranges of clauses said in other words but in full, so their
 * differences are shown as rewording. If part of a clause was left out, its
 * differences are still mistakes to work on.
 */
export function passedClauses(meaning: Meaning | null | undefined): Ranges {
    if (!meaning || !gradedOnMeaning(meaning)) {
        return [];
    }

    return meaning.clauses
        .filter(
            (clause) =>
                clause.score !== null &&
                (clause.complete ?? clause.status === 'passed'),
        )
        .map((clause): [number, number] => [clause.start, clause.end]);
}

/**
 * Why a Meaning-mode attempt got its grade (§5.3). Nothing for word-for-word
 * attempts, or when the words alone passed.
 */
export function MeaningNote({
    meaning,
    words,
}: {
    meaning: Meaning | null | undefined;
    words: DiffWord[];
}) {
    if (!meaning || meaning.outcome === 'not_needed') {
        return null;
    }

    const reason = rejection(meaning, words);
    const complete = meaning.kept == null || meaning.kept >= MOSTLY_KEPT;

    if (meaning.outcome === 'passed') {
        return (
            <p
                className="flex gap-2 rounded-md border border-grade-easy/40 bg-grade-easy/10 p-3 text-sm"
                data-meaning={meaning.outcome}
            >
                <CircleCheck
                    className="mt-0.5 size-4 shrink-0 text-grade-easy"
                    aria-hidden
                />
                <span>
                    <span className="font-semibold text-grade-easy">
                        {complete
                            ? 'Correct by meaning.'
                            : 'Passed on meaning.'}
                    </span>{' '}
                    <span className="text-muted-foreground">
                        {complete
                            ? 'The wording differed, but the meaning was kept, so this counts as remembered.'
                            : 'Nothing you said changed the meaning, but some of it was left out or unclear.'}
                        {meaning.kept != null && ` ${keptText(meaning.kept)}`}
                        {passedClauses(meaning).length > 0 &&
                            ' Parts with a double underline were said in your own words.'}
                    </span>
                </span>
            </p>
        );
    }

    return (
        <p
            className="text-sm text-muted-foreground"
            data-meaning={meaning.outcome}
        >
            {meaning.outcome === 'rejected' && (
                <>
                    <span className="font-medium text-foreground">
                        The meaning changed
                    </span>
                    {reason ? `: ${reason}` : '.'} Graded on the words.
                </>
            )}
            {meaning.outcome === 'overturned' && (
                <>
                    <span className="font-medium text-foreground">
                        The meaning changed
                    </span>
                    {reason ? `: ${reason}` : '.'} Not counted as remembered,
                    though most of the words matched.
                </>
            )}
            {meaning.outcome === 'raised' && meaning.kept != null && (
                <>
                    <span className="font-medium text-foreground">
                        Graded on the meaning.
                    </span>{' '}
                    {keptText(meaning.kept)}
                </>
            )}
            {meaning.outcome === 'incomplete' && (
                <>
                    <span className="font-medium text-foreground">
                        Too much was left out.
                    </span>{' '}
                    Nothing you said changed the meaning
                    {meaning.kept != null &&
                        `, but only ${meaning.kept}% of it was there`}
                    . Graded on the words.
                </>
            )}
            {meaning.outcome === 'unavailable' &&
                'Meaning check unavailable, so this was graded word for word.'}
            {meaning.outcome === 'not_checked' &&
                'A skipped or out-of-order part is graded on the words.'}
        </p>
    );
}

// Below this, say that something was left out, as it's no longer Good (§5.3).
const MOSTLY_KEPT = 90;

function keptText(kept: number) {
    return `You kept ${kept}% of the meaning, which set the grade and when it’s next due.`;
}

function rejection(meaning: Meaning, words: DiffWord[]) {
    const clause = meaning.clauses.find(
        (c) => !['fine', 'passed', 'unscored'].includes(c.status),
    );

    if (!clause) {
        return null;
    }

    const text = words
        .filter(
            (word) =>
                word.target &&
                word.target_index != null &&
                word.target_index >= clause.start &&
                word.target_index < clause.end,
        )
        .map((word) => word.target)
        .join(' ');
    const where = text ? ` in “${text}”` : '';

    switch (clause.status) {
        case 'negation':
            return `“${clause.detail}” was dropped or added${where}`;
        case 'missing_name':
            return `${clause.detail} wasn’t said${where}`;
        case 'hinted':
            return `a hint was used${where}`;
        case 'low_overlap':
            return 'too few of the words were said';
        case 'failed':
            return `different meaning${where}`;
        default:
            return null;
    }
}

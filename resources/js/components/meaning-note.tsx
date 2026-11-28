import { CircleCheck } from 'lucide-react';
import type { DiffWord } from '@/components/recitation-words';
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
};

export type Meaning = {
    outcome:
        | 'not_needed'
        | 'passed'
        | 'rejected'
        | 'overturned'
        | 'unavailable'
        | 'not_checked';
    threshold: number;
    score: number | null;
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
            Correct by meaning
        </span>
    );
}

/**
 * The target index ranges of clauses that passed on meaning, for underlining
 * them in the marked-up text.
 */
export function passedClauses(meaning: Meaning | null | undefined) {
    if (meaning?.outcome !== 'passed') {
        return [];
    }

    return meaning.clauses
        .filter((clause) => clause.status === 'passed')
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
                        Correct by meaning.
                    </span>{' '}
                    <span className="text-muted-foreground">
                        The wording differed, but the meaning was kept, so this
                        counts as remembered. Parts underlined in green were
                        said in your own words.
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
            {meaning.outcome === 'unavailable' &&
                'Meaning check unavailable, so this was graded word for word.'}
            {meaning.outcome === 'not_checked' &&
                'A skipped or out-of-order part is graded on the words.'}
        </p>
    );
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

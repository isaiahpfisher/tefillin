import { useState } from 'react';
import InputError from '@/components/input-error';
import { cn } from '@/lib/utils';

export type GradingMode = 'verbatim' | 'meaning';

// What each mode compares, and what it lets go. Word for word follows
// App\Grading\WordForWord, and Meaning resources/prompts/judge.md.
const MODES: Record<
    GradingMode,
    { title: string; detail: string; rules: string }
> = {
    verbatim: {
        title: 'Word for word',
        detail: 'Every word, exactly as written.',
        rules: 'Each changed, missing, or added word costs points, even “believes” for “believeth” or a dropped “and”. Capitalization, punctuation, and number forms don’t matter.',
    },
    meaning: {
        title: 'Meaning',
        detail: 'Every idea, in your own words.',
        rules: 'Leaving out an idea, changing it, or adding one costs points. Rewording, other words with the same meaning, and word order are fine.',
    },
};

// Whether recitations are graded on their words or their meaning.
export function GradingModeField({
    mode: savedMode,
    error,
}: {
    mode: GradingMode;
    error?: string;
}) {
    const [mode, setMode] = useState(savedMode);

    return (
        <fieldset className="grid gap-2">
            <legend className="mb-2 text-sm leading-none font-medium">
                Grade recitations on
            </legend>
            <div className="grid gap-3 sm:grid-cols-2">
                {(Object.keys(MODES) as GradingMode[]).map((value) => (
                    <label
                        key={value}
                        className={cn(
                            'flex cursor-pointer items-start gap-3 rounded-md border bg-background p-3 hover:bg-accent',
                            'has-checked:border-primary has-checked:bg-accent has-focus-visible:ring-2 has-focus-visible:ring-ring',
                        )}
                    >
                        <input
                            type="radio"
                            name="grading_mode"
                            value={value}
                            checked={mode === value}
                            onChange={() => setMode(value)}
                            className="mt-0.5 accent-primary"
                            aria-describedby={`grading_mode-${value}`}
                        />
                        <span className="grid gap-1">
                            <span className="text-sm font-medium">
                                {MODES[value].title}
                            </span>
                            <span
                                id={`grading_mode-${value}`}
                                className="text-sm text-muted-foreground"
                            >
                                {MODES[value].detail}
                            </span>
                        </span>
                    </label>
                ))}
            </div>
            <p className="text-sm text-muted-foreground" aria-live="polite">
                {MODES[mode].rules} Slips by the transcriber, restarts, and
                saying the reference never cost points.
            </p>
            <InputError message={error} />
        </fieldset>
    );
}

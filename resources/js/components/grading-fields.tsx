import { useState } from 'react';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';

const strictnessLevels = [
    {
        value: 'standard',
        title: 'Standard',
        description:
            'Small words like “the” and “and” can be dropped or swapped without counting against you.',
    },
    {
        value: 'verbatim',
        title: 'Verbatim',
        description: 'Every word counts.',
    },
    {
        value: 'meaning',
        title: 'Meaning',
        description:
            'Graded like Standard first. If that fails, a recitation in your own words still passes when every part keeps its meaning. A missing name still fails, and a dropped “not” fails even when the other words match.',
    },
];

export function GradingFields({
    strictness,
    threshold: savedThreshold,
    errors,
}: {
    strictness: string;
    threshold: number;
    errors: { strictness?: string; threshold?: string };
}) {
    const [threshold, setThreshold] = useState(savedThreshold);

    return (
        <>
            <fieldset className="grid gap-3">
                <legend className="mb-3 text-sm leading-none font-medium">
                    Strictness
                </legend>
                {strictnessLevels.map((level) => (
                    <label
                        key={level.value}
                        className="flex items-start gap-3 text-sm"
                    >
                        <input
                            type="radio"
                            name="strictness"
                            value={level.value}
                            defaultChecked={strictness === level.value}
                            className="mt-0.5 size-4 accent-primary"
                        />
                        <span>
                            <span className="font-medium">{level.title}</span>
                            <span className="block text-muted-foreground">
                                {level.description}
                            </span>
                        </span>
                    </label>
                ))}
                <p className="text-sm text-muted-foreground">
                    Meaning checks run on this computer and need the meaning
                    service running. Without it, recitations are graded word for
                    word.
                </p>
                <InputError message={errors.strictness} />
            </fieldset>

            <div className="grid gap-2">
                <div className="flex items-baseline justify-between gap-3">
                    <Label htmlFor="threshold">Score needed to pass</Label>
                    <output
                        htmlFor="threshold"
                        className="text-sm font-medium tabular-nums"
                    >
                        {threshold}%
                    </output>
                </div>
                <input
                    id="threshold"
                    name="threshold"
                    type="range"
                    min={50}
                    max={100}
                    value={threshold}
                    onChange={(event) =>
                        setThreshold(Number(event.target.value))
                    }
                    className="w-full accent-primary"
                />
                <p className="text-sm text-muted-foreground">
                    Score below this and the item comes back soon.
                </p>
                <InputError message={errors.threshold} />
            </div>
        </>
    );
}

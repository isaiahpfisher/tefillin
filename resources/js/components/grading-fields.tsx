import { useState } from 'react';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { errorProps } from '@/lib/utils';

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
            'Graded like Standard first. If that fails, a recitation in your own words still passes when every part keeps its meaning. How much of the meaning you keep sets when it’s next due. Another name for the same person is fine, such as “God” for “the LORD.” A missing name fails unless the words around it are almost all right. A dropped “not” fails even when the other words match.',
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
                            className="mt-0.5 size-4 shrink-0 accent-primary"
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
                    If the meaning check isn’t available, recitations are graded
                    word for word, and the results say so.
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
                    {...errorProps('threshold', errors.threshold)}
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
                    Score below this and the item comes back soon. Pass with 90%
                    or more and it’s graded Good, or Easy if it’s perfect. A
                    lower pass is Hard.
                </p>
                <InputError id="threshold-error" message={errors.threshold} />
            </div>
        </>
    );
}

import { useState } from 'react';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { errorProps } from '@/lib/utils';

// The score a recitation needs to pass, and the grades above it.
export function PassingScore({
    threshold: savedThreshold,
    error,
}: {
    threshold: number;
    error?: string;
}) {
    const [threshold, setThreshold] = useState(savedThreshold);

    return (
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
                {...errorProps('threshold', error)}
                name="threshold"
                type="range"
                min={50}
                max={100}
                value={threshold}
                onChange={(event) => setThreshold(Number(event.target.value))}
                className="w-full accent-primary"
            />
            <p className="text-sm text-muted-foreground">
                Score below this and it comes back tomorrow. A pass with every
                word there (98% or more) is graded Good and the gap before the
                next review grows. A pass with slips is Hard, and grows it less.
            </p>
            <InputError id="threshold-error" message={error} />
        </div>
    );
}

import { useState } from 'react';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn, errorProps } from '@/lib/utils';

export type ReviewPace = 'standard' | 'often';

const PACES: Record<ReviewPace, { title: string; detail: string }> = {
    standard: {
        title: 'Standard',
        detail: 'Gaps of about 1, 3, 8, then 19 days.',
    },
    often: {
        title: 'More often',
        detail: 'Gaps about a third shorter. More reviews, held tighter.',
    },
};

// How many new verses or cards Today suggests learning each day (§7.1).
export function NewPerDayField({
    value,
    error,
}: {
    value: number;
    error?: string;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor="new_per_day">New verses or cards a day</Label>
            <Select name="new_per_day" defaultValue={String(value)}>
                <SelectTrigger
                    id="new_per_day"
                    {...errorProps('new_per_day', error)}
                    className="w-full sm:w-40"
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {[0, 1, 2, 3, 4, 5].map((count) => (
                        <SelectItem key={count} value={String(count)}>
                            {count === 0 ? 'None' : count}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <p className="text-sm text-muted-foreground">
                Today adds this many from your library to learn after your
                reviews, oldest first.
            </p>
            <InputError id="new_per_day-error" message={error} />
        </div>
    );
}

// How often reviews come back: the chance of recall the schedule aims for (§3.2).
export function ReviewPaceField({
    pace: savedPace,
    error,
}: {
    pace: ReviewPace;
    error?: string;
}) {
    const [pace, setPace] = useState(savedPace);

    return (
        <fieldset className="grid gap-2">
            <legend className="mb-2 text-sm leading-none font-medium">
                How often reviews come back
            </legend>
            <div className="grid gap-3 sm:grid-cols-2">
                {(Object.keys(PACES) as ReviewPace[]).map((value) => (
                    <label
                        key={value}
                        className={cn(
                            'flex cursor-pointer items-start gap-3 rounded-md border bg-background p-3 hover:bg-accent',
                            'has-checked:border-primary has-checked:bg-accent has-focus-visible:ring-2 has-focus-visible:ring-ring',
                        )}
                    >
                        <input
                            type="radio"
                            name="review_pace"
                            value={value}
                            checked={pace === value}
                            onChange={() => setPace(value)}
                            className="mt-0.5 accent-primary"
                            aria-describedby={`review_pace-${value}`}
                        />
                        <span className="grid gap-1">
                            <span className="text-sm font-medium">
                                {PACES[value].title}
                            </span>
                            <span
                                id={`review_pace-${value}`}
                                className="text-sm text-muted-foreground"
                            >
                                {PACES[value].detail}
                            </span>
                        </span>
                    </label>
                ))}
            </div>
            <p className="text-sm text-muted-foreground">
                Each recitation with every word there makes the next gap longer,
                up to six months. A slip keeps it short. Only your first
                recitation of a verse each day moves its schedule.
            </p>
            <InputError message={error} />
        </fieldset>
    );
}

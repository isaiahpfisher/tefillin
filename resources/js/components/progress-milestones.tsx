import { Check } from 'lucide-react';
import { cn } from '@/lib/utils';

export type Milestone = {
    key: string;
    title: string;
    detail: string;
    current: number;
    target: number;
};

/**
 * Earned milestones are stamped in pencil, like the score on the results
 * page, all at the same slight tilt. The rest stay quiet until they're
 * earned, with only the next one showing how close it is.
 */
export function ProgressMilestones({
    milestones,
}: {
    milestones: Milestone[];
}) {
    const earned = milestones.filter(
        (milestone) => milestone.current >= milestone.target,
    );
    const next = milestones.find(
        (milestone) => milestone.current < milestone.target,
    );

    return (
        <section aria-labelledby="milestones-title" className="space-y-4">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="milestones-title" className="font-display text-2xl">
                    Milestones
                </h2>
                <p className="text-sm text-muted-foreground">
                    {earned.length} of {milestones.length} earned
                </p>
            </div>

            <ul className="grid gap-x-6 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
                {milestones.map((milestone) =>
                    milestone.current >= milestone.target ? (
                        <li key={milestone.key}>
                            <p
                                className="stamp-in flex w-max -rotate-2 items-center gap-1.5 font-pencil text-xl leading-tight text-grade-easy"
                                style={{
                                    animationDelay: `${earned.indexOf(milestone) * 70}ms`,
                                }}
                            >
                                <Check aria-hidden="true" className="size-4" />
                                {milestone.title}
                                <span className="sr-only"> (earned)</span>
                            </p>
                            <p className="mt-0.5 text-sm text-muted-foreground">
                                {milestone.detail}
                            </p>
                        </li>
                    ) : (
                        <li key={milestone.key}>
                            <p
                                className={cn(
                                    'flex items-baseline gap-2 font-medium',
                                    milestone !== next &&
                                        'text-muted-foreground',
                                )}
                            >
                                {milestone.title}
                                {milestone === next && (
                                    <span className="text-xs font-medium text-primary">
                                        Next up
                                    </span>
                                )}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                {milestone.detail} ·{' '}
                                {milestone.current.toLocaleString()} of{' '}
                                {milestone.target.toLocaleString()}
                            </p>
                            {milestone === next && (
                                <div
                                    aria-hidden="true"
                                    className="mt-1.5 h-1.5 overflow-hidden rounded-sm bg-muted"
                                >
                                    <div
                                        className="score-fill h-full bg-primary"
                                        style={{
                                            width: `${(milestone.current / milestone.target) * 100}%`,
                                        }}
                                    />
                                </div>
                            )}
                        </li>
                    ),
                )}
            </ul>
        </section>
    );
}

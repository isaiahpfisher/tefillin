import { cn } from '@/lib/utils';

// How loud the microphone is, so it's clear it can hear.
export function LevelMeter({ level }: { level: number }) {
    const bars = [0.15, 0.35, 0.55, 0.75, 0.95];

    return (
        <span aria-hidden="true" className="flex h-4 items-end gap-0.5">
            {bars.map((at, index) => (
                <span
                    key={index}
                    className={cn(
                        'w-1 rounded-[1px] motion-safe:transition-[height,background-color] motion-safe:duration-150',
                        level >= at ? 'bg-primary' : 'bg-border',
                    )}
                    style={{ height: `${30 + index * 17.5}%` }}
                />
            ))}
        </span>
    );
}

import { useEffect, useState } from 'react';

// Counts up to a number when it first appears, unless motion is reduced.
export function useCountUp(target: number) {
    const [value, setValue] = useState(() =>
        typeof window === 'undefined' ||
        window.matchMedia('(prefers-reduced-motion: reduce)').matches
            ? target
            : 0,
    );

    useEffect(() => {
        if (value === target) {
            return;
        }

        const started = performance.now();
        const duration = 700;
        let frame = 0;

        const step = (now: number) => {
            const progress = Math.min(1, (now - started) / duration);
            const eased = 1 - (1 - progress) ** 3;

            setValue(Math.round(target * eased));

            if (progress < 1) {
                frame = requestAnimationFrame(step);
            }
        };

        frame = requestAnimationFrame(step);

        return () => cancelAnimationFrame(frame);
        // Only once, from where it started.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [target]);

    return value;
}

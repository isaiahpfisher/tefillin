import { router } from '@inertiajs/react';
import { useCallback, useEffect, useRef } from 'react';

/**
 * While active, asks before the user leaves and loses something. Call the
 * returned function right before leaving on purpose.
 */
export function useLeaveWarning(active: boolean, message: string) {
    const allowed = useRef(false);

    useEffect(() => {
        if (!active) {
            return;
        }

        allowed.current = false;

        const onUnload = (event: BeforeUnloadEvent) => {
            if (!allowed.current) {
                event.preventDefault();
            }
        };

        // Links load ahead of time on hover, and saving isn't leaving.
        const stopListening = router.on('before', (event) => {
            const { prefetch, method } = event.detail.visit;

            if (prefetch || method !== 'get' || allowed.current) {
                return;
            }

            if (window.confirm(message)) {
                allowed.current = true;
            } else {
                event.preventDefault();
            }
        });

        window.addEventListener('beforeunload', onUnload);

        return () => {
            stopListening();
            window.removeEventListener('beforeunload', onUnload);
        };
    }, [active, message]);

    return useCallback(() => {
        allowed.current = true;
    }, []);
}

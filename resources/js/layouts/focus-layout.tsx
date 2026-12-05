import type { ReactNode } from 'react';

/**
 * For reciting and learning: one card and nothing else to click while the
 * microphone is on. Each page draws its own FocusBar, since it knows what's
 * at stake if the user leaves.
 */
export default function FocusLayout({ children }: { children: ReactNode }) {
    return (
        <div className="flex min-h-screen w-full flex-col">
            <main className="mx-auto flex w-full max-w-3xl flex-1 flex-col">
                {children}
            </main>
        </div>
    );
}

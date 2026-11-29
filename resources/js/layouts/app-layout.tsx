import type { ReactNode } from 'react';
import { AppHeader } from '@/components/app-header';

export default function AppLayout({ children }: { children: ReactNode }) {
    return (
        <div className="flex min-h-screen w-full flex-col">
            <AppHeader />
            <main className="mx-auto flex w-full max-w-4xl flex-1 flex-col">
                {children}
            </main>
        </div>
    );
}

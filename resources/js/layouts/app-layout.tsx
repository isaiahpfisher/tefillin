import { AppHeader } from '@/components/app-header';
import type { AppLayoutProps } from '@/types';

export default function AppLayout({
    breadcrumbs = [],
    children,
}: AppLayoutProps) {
    return (
        <div className="flex min-h-screen w-full flex-col">
            <AppHeader breadcrumbs={breadcrumbs} />
            <main className="mx-auto flex w-full max-w-4xl flex-1 flex-col">
                {children}
            </main>
        </div>
    );
}

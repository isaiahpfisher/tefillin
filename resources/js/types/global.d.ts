import type { Auth } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            esvEnabled: boolean;
            fakeServices: Array<'whisper' | 'esv' | 'claude'>;
            [key: string]: unknown;
        };
    }
}

import type { InertiaLinkProps } from '@inertiajs/react';
import { clsx } from 'clsx';
import type { ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

export function toUrl(url: NonNullable<InertiaLinkProps['href']>): string {
    return typeof url === 'string' ? url : url.url;
}

/**
 * Links a field to its error, shown by an InputError with the id
 * `${id}-error`, so screen readers read them together.
 */
export function errorProps(id: string, message?: string) {
    return message
        ? { 'aria-invalid': true, 'aria-describedby': `${id}-error` }
        : {};
}

/** "John 3:16 · KJV", unless the name already says, as in "Psalm 1 (ESV)". */
export function withTranslation(name: string, translation: string | null) {
    return translation && !name.includes(translation)
        ? `${name} · ${translation}`
        : name;
}

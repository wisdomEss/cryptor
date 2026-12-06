import type { InertiaLinkProps } from '@inertiajs/vue3';
import { clsx, type ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

export function toUrl(href: NonNullable<InertiaLinkProps['href']>) {
    return typeof href === 'string' ? href : href?.url;
}

/**
 * URL absolue (avec le domaine) à partir d'une URL relative Wayfinder : pour un lien
 * destiné à être copié ou partagé hors de l'application.
 */
export function absoluteUrl(path: string): string {
    return new URL(path, window.location.origin).toString();
}

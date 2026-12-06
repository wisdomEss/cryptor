export * from './auth';
export * from './navigation';
export * from './ui';

import type { Auth } from './auth';

export type AppPageProps<
    T extends Record<string, unknown> = Record<string, unknown>,
> = T & {
    name: string;
    locale: string;
    locales: Record<string, string>;
    contact: { email: string; location: string | null } | null;
    auth: Auth;
    sidebarOpen: boolean;
    [key: string]: unknown;
};

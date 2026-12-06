import type { t as translate, tc as translateChoice } from '@/lib/i18n';
import type { AppPageProps } from './index';

// Extend ImportMeta interface for Vite...
declare module 'vite/client' {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME: string;
        [key: string]: string | boolean | undefined;
    }

    interface ImportMeta {
        readonly env: ImportMetaEnv;
        readonly glob: <T>(pattern: string) => Record<string, () => Promise<T>>;
    }
}

declare module '@inertiajs/core' {
    interface PageProps extends InertiaPageProps, AppPageProps {}
}

declare module 'vue' {
    interface ComponentCustomProperties {
        $inertia: typeof Router;
        $page: Page;
        $headManager: ReturnType<typeof createHeadManager>;
        /** Traduction d'un texte source anglais (voir lib/i18n.ts). */
        $t: typeof translate;
        /** Traduction avec pluriel (voir lib/i18n.ts). */
        $tc: typeof translateChoice;
    }
}

<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

import legalRoutes from '@/routes/legal';
</script>

<template>
    <!-- Avertissement et liens légaux, en pied des pages publiques. -->
    <div
        class="mx-auto max-w-4xl space-y-3 text-center text-xs leading-relaxed"
    >
        <p class="text-gray-500 dark:text-gray-400">
            {{
                $t(
                    'Cryptor produces simple electronic signatures. It is not a qualified trust service provider and does not verify users’ identities: the legal value of a signature depends on the applicable law and on its use. Verification results are technical findings, not legal advice. Service provided as is, without warranty: keep your own copies of your documents.',
                )
            }}
        </p>
        <nav
            class="flex flex-wrap justify-center gap-x-4 gap-y-1 text-gray-600 dark:text-gray-300"
        >
            <Link :href="legalRoutes.notice.url()" class="hover:underline">{{
                $t('Legal notice')
            }}</Link>
            <Link :href="legalRoutes.terms.url()" class="hover:underline">{{
                $t('Terms of use')
            }}</Link>
            <Link :href="legalRoutes.privacy.url()" class="hover:underline">{{
                $t('Privacy policy')
            }}</Link>
        </nav>
    </div>
</template>

<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

import PublicLayout from '@/layouts/PublicLayout.vue';

defineProps<{
    page: 'notice' | 'terms' | 'privacy';
    title: string;
    /** HTML produit côté serveur depuis resources/legal/*.md (HTML brut refusé). */
    html: string;
}>();
</script>

<template>
    <Head :title="title" />

    <PublicLayout>
        <article
            class="mx-auto max-w-3xl text-gray-700 dark:text-gray-300 [&_a]:underline [&_em]:text-sm [&_em]:text-gray-500 dark:[&_em]:text-gray-400 [&_h1]:mb-2 [&_h1]:text-3xl [&_h1]:font-bold [&_h1]:text-gray-900 dark:[&_h1]:text-white [&_h2]:mt-10 [&_h2]:mb-3 [&_h2]:text-xl [&_h2]:font-semibold [&_h2]:text-gray-900 dark:[&_h2]:text-white [&_li]:mt-1.5 [&_p]:mt-3 [&_p]:leading-relaxed [&_strong]:font-semibold [&_ul]:mt-2 [&_ul]:list-disc [&_ul]:pl-6"
            v-html="html"
        />
    </PublicLayout>
</template>

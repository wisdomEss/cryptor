<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import Heading from '@/components/Heading.vue';
import LanguageSwitcher from '@/components/LanguageSwitcher.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { t } from '@/lib/i18n';
import { edit } from '@/routes/appearance';
import { type BreadcrumbItem } from '@/types';

const breadcrumbItems = computed<BreadcrumbItem[]>(() => [
    {
        title: t('Appearance settings'),
        href: edit().url,
    },
]);
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbItems">
        <Head :title="$t('Appearance settings')" />

        <h1 class="sr-only">{{ $t('Appearance Settings') }}</h1>

        <SettingsLayout>
            <div class="space-y-6">
                <Heading
                    variant="small"
                    :title="$t('Appearance settings')"
                    :description="
                        $t('Update your account\'s appearance settings')
                    "
                />
                <AppearanceTabs />
            </div>

            <div class="space-y-6">
                <Heading
                    variant="small"
                    :title="$t('Language')"
                    :description="$t('Choose the language of the interface')"
                />
                <LanguageSwitcher />
            </div>
        </SettingsLayout>
    </AppLayout>
</template>

<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Check, Languages } from 'lucide-vue-next';
import { computed } from 'vue';

import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { t } from '@/lib/i18n';
import { update as updateLocale } from '@/routes/locale';

const page = usePage();
const current = computed(() => page.props.locale);
const locales = computed(() => page.props.locales);

/** Le serveur mémorise le choix (cookie et compte) puis renvoie la page dans la nouvelle langue. */
function choose(code: string) {
    if (code === current.value) {
        return;
    }

    router.post(
        updateLocale.url(),
        { locale: code },
        { preserveScroll: true, preserveState: true },
    );
}
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <Button
                variant="ghost"
                size="sm"
                class="gap-1.5"
                :title="t('Change language')"
                :aria-label="t('Change language')"
            >
                <Languages class="size-4" />
                <span class="text-xs font-medium uppercase">{{ current }}</span>
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end">
            <DropdownMenuItem
                v-for="(label, code) in locales"
                :key="code"
                :lang="code"
                @select="choose(String(code))"
            >
                <Check
                    class="size-4"
                    :class="code === current ? 'opacity-100' : 'opacity-0'"
                />
                {{ label }}
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>

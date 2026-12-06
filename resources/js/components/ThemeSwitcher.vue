<script setup lang="ts">
import { Check, Monitor, Moon, Sun } from 'lucide-vue-next';
import { computed } from 'vue';

import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useAppearance } from '@/composables/useAppearance';
import { t } from '@/lib/i18n';
import type { Appearance } from '@/types';

/**
 * Choix du thème (clair, sombre, celui du système), accessible sans compte.
 * Mémorisé dans le navigateur (localStorage + cookie lu par le serveur pour éviter un flash).
 */
const { appearance, updateAppearance } = useAppearance();

const options = computed(() => [
    { value: 'light' as Appearance, icon: Sun, label: t('Light') },
    { value: 'dark' as Appearance, icon: Moon, label: t('Dark') },
    { value: 'system' as Appearance, icon: Monitor, label: t('System') },
]);

const currentIcon = computed(
    () =>
        options.value.find((o) => o.value === appearance.value)?.icon ??
        Monitor,
);
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <Button
                variant="ghost"
                size="sm"
                :title="t('Change theme')"
                :aria-label="t('Change theme')"
            >
                <component :is="currentIcon" class="size-4" />
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end">
            <DropdownMenuItem
                v-for="option in options"
                :key="option.value"
                @select="updateAppearance(option.value)"
            >
                <Check
                    class="size-4"
                    :class="
                        option.value === appearance
                            ? 'opacity-100'
                            : 'opacity-0'
                    "
                />
                <component :is="option.icon" class="size-4" />
                {{ option.label }}
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>

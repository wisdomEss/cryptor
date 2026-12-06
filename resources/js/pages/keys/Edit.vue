<!-- resources/js/pages/keys/Edit.vue -->
<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ChevronLeft } from 'lucide-vue-next';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';

import {
    Card,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { t } from '@/lib/i18n';
import { dashboard } from '@/routes';
import keyRoutes from '@/routes/keys';
import { type BreadcrumbItem } from '@/types';

interface KeyEditData {
    id: number;
    key_name: string;
    algorithm_used: string;
    key_size: number;
    is_default: boolean;
    is_active: boolean;
    is_revoked: boolean;
    valid_to?: string | null;
    certificate_issuer?: string | null;
}

const props = defineProps<{
    keyData: KeyEditData;
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: t('Dashboard'), href: dashboard.url() },
    { title: t('Keys'), href: keyRoutes.index.url() },
    {
        title: props.keyData.key_name,
        href: keyRoutes.show.url(props.keyData.id),
    },
    { title: t('Edit'), href: keyRoutes.edit.url(props.keyData.id) },
]);

const form = useForm({
    key_name: props.keyData.key_name,
    is_default: props.keyData.is_default,
    valid_to: props.keyData.valid_to ?? '',
});

const submit = () => {
    form.put(keyRoutes.update.url(props.keyData.id), {
        preserveScroll: true,
    });
};
</script>

<template>
    <Head :title="$t('Edit Key')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto w-full max-w-2xl space-y-6 p-4">
            <Button variant="ghost" size="sm" as-child>
                <a :href="keyRoutes.show.url(keyData.id)">
                    <ChevronLeft class="mr-1 h-4 w-4" />
                    {{ $t('Back to key') }}
                </a>
            </Button>

            <Card>
                <CardHeader>
                    <CardTitle>{{ $t('Edit Key') }}</CardTitle>
                    <CardDescription>
                        {{
                            $t(
                                'Update the metadata for “:name”. The cryptographic material itself cannot be changed; revoke the key and create a new one if you need different key material.',
                                { name: keyData.key_name },
                            )
                        }}
                    </CardDescription>
                </CardHeader>

                <form @submit.prevent="submit">
                    <CardContent class="space-y-6">
                        <div class="space-y-2">
                            <Label for="key_name">{{ $t('Key name') }}</Label>
                            <Input
                                id="key_name"
                                v-model="form.key_name"
                                required
                                maxlength="255"
                            />
                            <InputError :message="form.errors.key_name" />
                        </div>

                        <div
                            class="flex items-center justify-between rounded-lg border p-4"
                        >
                            <div class="space-y-0.5">
                                <Label for="is_default">{{
                                    $t('Default key')
                                }}</Label>
                                <p class="text-sm text-muted-foreground">
                                    {{
                                        $t(
                                            'Use this key by default when signing new documents.',
                                        )
                                    }}
                                </p>
                            </div>
                            <input
                                id="is_default"
                                v-model="form.is_default"
                                type="checkbox"
                                class="h-4 w-4"
                                :disabled="
                                    keyData.is_revoked || !keyData.is_active
                                "
                            />
                        </div>

                        <div class="space-y-2">
                            <Label for="valid_to">{{
                                $t('Valid until')
                            }}</Label>
                            <p class="text-xs text-muted-foreground">
                                {{
                                    $t(
                                        "You can shorten the validity, not extend it beyond the certificate. Leave empty to use the certificate's expiry.",
                                    )
                                }}
                            </p>
                            <Input
                                id="valid_to"
                                v-model="form.valid_to"
                                type="date"
                            />
                            <InputError :message="form.errors.valid_to" />
                        </div>

                        <div class="space-y-2 rounded-lg border p-4">
                            <Label>{{ $t('Certificate') }}</Label>
                            <p class="text-sm text-muted-foreground">
                                {{ $t('Issued by') }}
                                <span class="font-medium text-foreground">{{
                                    keyData.certificate_issuer ?? $t('unknown')
                                }}</span>.
                                {{
                                    $t(
                                        'The certificate and its issuer are set by the certificate authority and cannot be edited. The key can never be valid beyond its certificate.',
                                    )
                                }}
                            </p>
                        </div>
                    </CardContent>

                    <CardFooter class="flex justify-end gap-3">
                        <Button type="button" variant="outline" as-child>
                            <a :href="keyRoutes.show.url(keyData.id)">{{
                                $t('Cancel')
                            }}</a>
                        </Button>
                        <Button type="submit" :disabled="form.processing">{{
                            $t('Save changes')
                        }}</Button>
                    </CardFooter>
                </form>
            </Card>
        </div>
    </AppLayout>
</template>

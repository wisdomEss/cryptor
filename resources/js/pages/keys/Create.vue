<!-- resources/js/pages/Keys/Create.vue -->
<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { KeyRound, Info, ChevronLeft, LoaderCircle } from 'lucide-vue-next';
import { ref, computed } from 'vue';

import InputError from '@/components/InputError.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import AppLayout from '@/layouts/AppLayout.vue';
import { t } from '@/lib/i18n';
import { dashboard } from '@/routes';
import keyRoutes from '@/routes/keys';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    {
        title: t('Dashboard'),
        href: dashboard.url(),
    },
    {
        title: t('Keys'),
        href: keyRoutes.index.url(),
    },
    {
        title: t('Generate Key'),
        href: keyRoutes.create.url(),
    },
]);

interface KeyForm {
    key_name: string;
    algorithm: 'rsa' | 'ecdsa';
    key_size: '2048' | '4096';
    valid_days: string;
    set_as_default: boolean;
}

const form = useForm<KeyForm>({
    key_name: '',
    algorithm: 'rsa',
    key_size: '2048',
    valid_days: '365',
    set_as_default: false,
});

const showAdvanced = ref(false);

const isSubmitting = computed(() => form.processing);

// computed : les textes suivent un changement de langue sans recharger la page.
const algorithmDescriptions = computed(() => ({
    rsa: {
        title: 'RSA',
        description: t(
            'Rivest–Shamir–Adleman: the widely supported industry standard',
        ),
        strengths: [
            t('Very widely supported'),
            t('Long track record'),
            t('Also suited to encryption'),
        ],
        weaknesses: [
            t('Slower than ECDSA'),
            t('Longer keys for the same security level'),
        ],
    },
    ecdsa: {
        title: 'ECDSA',
        description: t(
            'Elliptic Curve Digital Signature Algorithm: faster, with shorter keys',
        ),
        strengths: [t('Shorter keys'), t('Faster'), t('Strong security')],
        weaknesses: [t('Less widely supported than RSA'), t('More complex')],
    },
}));

const submitForm = () => {
    form.post(keyRoutes.store.url());
};
</script>

<template>
    <Head :title="$t('Generate Key Pair')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-6 p-6">
            <!-- Header -->
            <div class="flex items-center gap-4">
                <Button variant="ghost" size="icon" as-child>
                    <Link :href="keyRoutes.index.url()">
                        <ChevronLeft class="h-4 w-4" />
                    </Link>
                </Button>
                <div>
                    <h1 class="text-2xl font-bold tracking-tight">
                        {{ $t('Generate Key Pair') }}
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        {{
                            $t(
                                'Create a new cryptographic key pair for signing documents',
                            )
                        }}
                    </p>
                </div>
            </div>

            <div class="mx-auto w-full max-w-3xl">
                <form @submit.prevent="submitForm">
                    <Card>
                        <CardHeader>
                            <CardTitle>{{ $t('Key Configuration') }}</CardTitle>
                            <CardDescription>
                                {{
                                    $t(
                                        'Choose the algorithm and parameters for your key pair',
                                    )
                                }}
                            </CardDescription>
                        </CardHeader>
                        <CardContent class="space-y-6">
                            <!-- Key Name -->
                            <div class="grid gap-2">
                                <Label for="key_name">{{
                                    $t('Key Name')
                                }}</Label>
                                <Input
                                    id="key_name"
                                    v-model="form.key_name"
                                    :placeholder="
                                        $t('e.g., My Signing Key 2026')
                                    "
                                    required
                                />
                                <p class="text-sm text-muted-foreground">
                                    {{
                                        $t(
                                            'A friendly name to identify this key',
                                        )
                                    }}
                                </p>
                                <InputError :message="form.errors.key_name" />
                            </div>

                            <!-- Algorithm Selection -->
                            <div class="grid gap-2">
                                <Label>{{ $t('Algorithm') }}</Label>
                                <Tabs v-model="form.algorithm" class="w-full">
                                    <TabsList class="grid w-full grid-cols-2">
                                        <TabsTrigger value="rsa"
                                            >RSA</TabsTrigger
                                        >
                                        <TabsTrigger value="ecdsa"
                                            >ECDSA</TabsTrigger
                                        >
                                    </TabsList>
                                    <TabsContent value="rsa" class="mt-4">
                                        <div class="rounded-lg border p-4">
                                            <h4 class="font-medium">
                                                {{
                                                    algorithmDescriptions.rsa
                                                        .title
                                                }}
                                            </h4>
                                            <p
                                                class="mt-1 text-sm text-muted-foreground"
                                            >
                                                {{
                                                    algorithmDescriptions.rsa
                                                        .description
                                                }}
                                            </p>
                                            <div
                                                class="mt-3 grid grid-cols-2 gap-4"
                                            >
                                                <div>
                                                    <span
                                                        class="text-xs font-medium"
                                                        >{{
                                                            $t('Advantages')
                                                        }}</span
                                                    >
                                                    <ul
                                                        class="mt-1 list-inside list-disc text-xs text-muted-foreground"
                                                    >
                                                        <li
                                                            v-for="item in algorithmDescriptions
                                                                .rsa.strengths"
                                                            :key="item"
                                                        >
                                                            {{ item }}
                                                        </li>
                                                    </ul>
                                                </div>
                                                <div>
                                                    <span
                                                        class="text-xs font-medium"
                                                        >{{
                                                            $t('Considerations')
                                                        }}</span
                                                    >
                                                    <ul
                                                        class="mt-1 list-inside list-disc text-xs text-muted-foreground"
                                                    >
                                                        <li
                                                            v-for="item in algorithmDescriptions
                                                                .rsa.weaknesses"
                                                            :key="item"
                                                        >
                                                            {{ item }}
                                                        </li>
                                                    </ul>
                                                </div>
                                            </div>
                                        </div>
                                    </TabsContent>
                                    <TabsContent value="ecdsa" class="mt-4">
                                        <div class="rounded-lg border p-4">
                                            <h4 class="font-medium">
                                                {{
                                                    algorithmDescriptions.ecdsa
                                                        .title
                                                }}
                                            </h4>
                                            <p
                                                class="mt-1 text-sm text-muted-foreground"
                                            >
                                                {{
                                                    algorithmDescriptions.ecdsa
                                                        .description
                                                }}
                                            </p>
                                            <div
                                                class="mt-3 grid grid-cols-2 gap-4"
                                            >
                                                <div>
                                                    <span
                                                        class="text-xs font-medium"
                                                        >{{
                                                            $t('Advantages')
                                                        }}</span
                                                    >
                                                    <ul
                                                        class="mt-1 list-inside list-disc text-xs text-muted-foreground"
                                                    >
                                                        <li
                                                            v-for="item in algorithmDescriptions
                                                                .ecdsa
                                                                .strengths"
                                                            :key="item"
                                                        >
                                                            {{ item }}
                                                        </li>
                                                    </ul>
                                                </div>
                                                <div>
                                                    <span
                                                        class="text-xs font-medium"
                                                        >{{
                                                            $t('Considerations')
                                                        }}</span
                                                    >
                                                    <ul
                                                        class="mt-1 list-inside list-disc text-xs text-muted-foreground"
                                                    >
                                                        <li
                                                            v-for="item in algorithmDescriptions
                                                                .ecdsa
                                                                .weaknesses"
                                                            :key="item"
                                                        >
                                                            {{ item }}
                                                        </li>
                                                    </ul>
                                                </div>
                                            </div>
                                        </div>
                                    </TabsContent>
                                </Tabs>
                                <InputError :message="form.errors.algorithm" />
                            </div>

                            <!-- Key Size (RSA only) -->
                            <div
                                v-if="form.algorithm === 'rsa'"
                                class="grid gap-2"
                            >
                                <Label>{{ $t('Key Size') }}</Label>
                                <RadioGroup
                                    v-model="form.key_size"
                                    class="flex gap-4"
                                >
                                    <div class="flex items-center gap-2">
                                        <RadioGroupItem
                                            id="key_size_2048"
                                            value="2048"
                                        />
                                        <Label
                                            for="key_size_2048"
                                            class="cursor-pointer font-normal"
                                        >
                                            {{ $t('2048 bits (recommended)') }}
                                        </Label>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <RadioGroupItem
                                            id="key_size_4096"
                                            value="4096"
                                        />
                                        <Label
                                            for="key_size_4096"
                                            class="cursor-pointer font-normal"
                                        >
                                            {{ $t('4096 bits (more secure)') }}
                                        </Label>
                                    </div>
                                </RadioGroup>
                                <p class="text-sm text-muted-foreground">
                                    {{
                                        $t(
                                            'Larger keys are more secure but slower to generate and use',
                                        )
                                    }}
                                </p>
                                <InputError :message="form.errors.key_size" />
                            </div>

                            <!-- Validity Period -->
                            <div class="grid gap-2">
                                <Label>{{ $t('Validity Period') }}</Label>
                                <Select v-model="form.valid_days">
                                    <SelectTrigger>
                                        <SelectValue
                                            :placeholder="
                                                $t('Select validity period')
                                            "
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="30">{{
                                            $t('30 days')
                                        }}</SelectItem>
                                        <SelectItem value="90">{{
                                            $t('90 days')
                                        }}</SelectItem>
                                        <SelectItem value="180">{{
                                            $t('6 months')
                                        }}</SelectItem>
                                        <SelectItem value="365">{{
                                            $t('1 year')
                                        }}</SelectItem>
                                        <SelectItem value="730">{{
                                            $t('2 years')
                                        }}</SelectItem>
                                        <SelectItem value="3650">{{
                                            $t('10 years (maximum)')
                                        }}</SelectItem>
                                    </SelectContent>
                                </Select>
                                <p class="text-sm text-muted-foreground">
                                    {{
                                        $t(
                                            'How long this key should remain valid',
                                        )
                                    }}
                                </p>
                                <InputError :message="form.errors.valid_days" />
                            </div>

                            <!-- Advanced Options -->
                            <div class="space-y-4">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    class="h-auto p-0 font-normal"
                                    @click="showAdvanced = !showAdvanced"
                                >
                                    {{
                                        showAdvanced
                                            ? $t('Hide advanced options')
                                            : $t('Show advanced options')
                                    }}
                                </Button>

                                <div
                                    v-if="showAdvanced"
                                    class="flex items-start gap-3"
                                >
                                    <Checkbox
                                        id="set_as_default"
                                        v-model="form.set_as_default"
                                    />
                                    <div class="grid gap-1 leading-none">
                                        <Label for="set_as_default">{{
                                            $t('Set as default key')
                                        }}</Label>
                                        <p
                                            class="text-sm text-muted-foreground"
                                        >
                                            {{
                                                $t(
                                                    'Use this key by default for new signatures',
                                                )
                                            }}
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <!-- Security Notice -->
                            <Alert>
                                <Info class="h-4 w-4" />
                                <AlertTitle>{{
                                    $t('Security Notice')
                                }}</AlertTitle>
                                <AlertDescription>
                                    {{
                                        $t(
                                            'Your private key will be encrypted and stored securely. However, you should always keep a backup of your keys in a safe location.',
                                        )
                                    }}
                                </AlertDescription>
                            </Alert>
                        </CardContent>
                        <CardFooter class="flex justify-between">
                            <Button type="button" variant="outline" as-child>
                                <Link :href="keyRoutes.index.url()">
                                    {{ $t('Cancel') }}
                                </Link>
                            </Button>
                            <Button type="submit" :disabled="isSubmitting">
                                <LoaderCircle
                                    v-if="isSubmitting"
                                    class="mr-2 h-4 w-4 animate-spin"
                                />
                                <KeyRound v-else class="mr-2 h-4 w-4" />
                                {{ $t('Generate Key Pair') }}
                            </Button>
                        </CardFooter>
                    </Card>
                </form>
            </div>
        </div>
    </AppLayout>
</template>

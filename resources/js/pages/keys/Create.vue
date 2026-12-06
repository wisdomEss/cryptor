<!-- resources/js/pages/Keys/Create.vue -->
<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { usePage } from '@inertiajs/vue3';
import { KeyRound, Info, ChevronLeft, LoaderCircle } from 'lucide-vue-next';
import { ref, computed } from 'vue';
import { route as ziggyRoute } from 'ziggy-js';
import type { Config } from 'ziggy-js';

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
import { type BreadcrumbItem } from '@/types';

// Configuration Ziggy
const page = usePage();
const ziggy = page.props.ziggy as Config;

const route = (name: string, params?: any) => {
    return ziggyRoute(name, params, true, ziggy);
};

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: route('dashboard'),
    },
    {
        title: 'Keys',
        href: route('keys.index'),
    },
    {
        title: 'Generate Key',
        href: route('keys.create'),
    },
];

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

const algorithmDescriptions = {
    rsa: {
        title: 'RSA',
        description:
            'Rivest-Shamir-Adleman - Standard industriel largement supporté',
        strengths: [
            'Très compatible',
            'Bon pour le chiffrement',
            'Testé et approuvé',
        ],
        weaknesses: [
            'Plus lent que ECDSA',
            'Clés plus longues pour même sécurité',
        ],
    },
    ecdsa: {
        title: 'ECDSA',
        description:
            'Elliptic Curve Digital Signature Algorithm - Plus rapide avec des clés plus courtes',
        strengths: ['Clés plus courtes', 'Plus rapide', 'Bonne sécurité'],
        weaknesses: ['Moins compatible que RSA', 'Plus complexe'],
    },
};

const submitForm = () => {
    form.post(route('keys.store'));
};
</script>

<template>
    <Head title="Generate Key Pair" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-6 p-6">
            <!-- Header -->
            <div class="flex items-center gap-4">
                <Button variant="ghost" size="icon" as-child>
                    <Link :href="route('keys.index')">
                        <ChevronLeft class="h-4 w-4" />
                    </Link>
                </Button>
                <div>
                    <h1 class="text-2xl font-bold tracking-tight">
                        Generate Key Pair
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        Create a new cryptographic key pair for signing
                        documents
                    </p>
                </div>
            </div>

            <div class="mx-auto w-full max-w-3xl">
                <form @submit.prevent="submitForm">
                    <Card>
                        <CardHeader>
                            <CardTitle>Key Configuration</CardTitle>
                            <CardDescription>
                                Choose the algorithm and parameters for your key
                                pair
                            </CardDescription>
                        </CardHeader>
                        <CardContent class="space-y-6">
                            <!-- Key Name -->
                            <div class="grid gap-2">
                                <Label for="key_name">Key Name</Label>
                                <Input
                                    id="key_name"
                                    v-model="form.key_name"
                                    placeholder="e.g., My Signing Key 2026"
                                    required
                                />
                                <p class="text-sm text-muted-foreground">
                                    A friendly name to identify this key
                                </p>
                                <InputError :message="form.errors.key_name" />
                            </div>

                            <!-- Algorithm Selection -->
                            <div class="grid gap-2">
                                <Label>Algorithm</Label>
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
                                                        >Advantages</span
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
                                                        >Considerations</span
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
                                                        >Advantages</span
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
                                                        >Considerations</span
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
                                <Label>Key Size</Label>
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
                                            2048 bits (recommended)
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
                                            4096 bits (more secure)
                                        </Label>
                                    </div>
                                </RadioGroup>
                                <p class="text-sm text-muted-foreground">
                                    Larger keys are more secure but slower to
                                    generate and use
                                </p>
                                <InputError :message="form.errors.key_size" />
                            </div>

                            <!-- Validity Period -->
                            <div class="grid gap-2">
                                <Label>Validity Period</Label>
                                <Select v-model="form.valid_days">
                                    <SelectTrigger>
                                        <SelectValue
                                            placeholder="Select validity period"
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="30"
                                            >30 days</SelectItem
                                        >
                                        <SelectItem value="90"
                                            >90 days</SelectItem
                                        >
                                        <SelectItem value="180"
                                            >6 months</SelectItem
                                        >
                                        <SelectItem value="365"
                                            >1 year</SelectItem
                                        >
                                        <SelectItem value="730"
                                            >2 years</SelectItem
                                        >
                                        <SelectItem value="3650"
                                            >10 years (maximum)</SelectItem
                                        >
                                    </SelectContent>
                                </Select>
                                <p class="text-sm text-muted-foreground">
                                    How long this key should remain valid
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
                                    {{ showAdvanced ? 'Hide' : 'Show' }}
                                    advanced options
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
                                        <Label for="set_as_default"
                                            >Set as default key</Label
                                        >
                                        <p
                                            class="text-sm text-muted-foreground"
                                        >
                                            Use this key by default for new
                                            signatures
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <!-- Security Notice -->
                            <Alert>
                                <Info class="h-4 w-4" />
                                <AlertTitle>Security Notice</AlertTitle>
                                <AlertDescription>
                                    Your private key will be encrypted and
                                    stored securely. However, you should always
                                    keep a backup of your keys in a safe
                                    location.
                                </AlertDescription>
                            </Alert>
                        </CardContent>
                        <CardFooter class="flex justify-between">
                            <Button type="button" variant="outline" as-child>
                                <Link :href="route('keys.index')">
                                    Cancel
                                </Link>
                            </Button>
                            <Button type="submit" :disabled="isSubmitting">
                                <LoaderCircle
                                    v-if="isSubmitting"
                                    class="mr-2 h-4 w-4 animate-spin"
                                />
                                <KeyRound v-else class="mr-2 h-4 w-4" />
                                Generate Key Pair
                            </Button>
                        </CardFooter>
                    </Card>
                </form>
            </div>
        </div>
    </AppLayout>
</template>

<!-- resources/js/pages/verifications/Index.vue -->
<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ShieldCheck,
    History,
    FileText,
    CheckCircle2,
    XCircle,
    Clock,
    Globe,
    User,
    Eye,
    Copy,
    MoreHorizontal,
    Search,
} from 'lucide-vue-next';
import { ref, computed } from 'vue';

import Pagination from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
    CardFooter,
} from '@/components/ui/card';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime, t, verificationTypeLabel } from '@/lib/i18n';
import { absoluteUrl } from '@/lib/utils';
import { dashboard } from '@/routes';
import signatureRoutes from '@/routes/signatures';
import verificationRoutes from '@/routes/verifications';
import { type BreadcrumbItem } from '@/types';

interface Verification {
    id: number;
    signature: {
        id: number;
        file_name: string;
        signer_name: string;
    };
    result: boolean;
    verification_type: string;
    is_public_verification: boolean;
    verified_at: string;
    verification_duration_ms: number;
    verifier: {
        id: number;
        name: string;
        email: string;
    } | null;
    token?: string;
}

const props = defineProps<{
    verifications: Verification[];
    stats: { valid: number; invalid: number; public: number };
    filters?: {
        search?: string;
        result?: string;
        type?: string;
        date_from?: string;
        date_to?: string;
    };
    pagination?: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    {
        title: t('Dashboard'),
        href: dashboard.url(),
    },
    {
        title: t('Verification'),
        href: '#',
    },
    {
        title: t('History'),
        href: verificationRoutes.index.url(),
    },
]);

// États des filtres
const search = ref(props.filters?.search || '');
const resultFilter = ref(props.filters?.result || 'all');
const typeFilter = ref(props.filters?.type || 'all');
const dateFrom = ref(props.filters?.date_from || '');
const dateTo = ref(props.filters?.date_to || '');

// Fonction pour récupérer les paramètres actuels
const getCurrentParams = () => {
    const params: Record<string, any> = {};

    if (search.value) params.search = search.value;
    if (resultFilter.value !== 'all') params.result = resultFilter.value;
    if (typeFilter.value !== 'all') params.type = typeFilter.value;
    if (dateFrom.value) params.date_from = dateFrom.value;
    if (dateTo.value) params.date_to = dateTo.value;

    return params;
};

// Appliquer les filtres : visite Inertia (seules les données changent), pas un
// rechargement complet de la page et de ses assets.
const applyFilters = () => {
    router.get(verificationRoutes.index.url(), getCurrentParams(), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

// Réinitialiser les filtres
const resetFilters = () => {
    search.value = '';
    resultFilter.value = 'all';
    typeFilter.value = 'all';
    dateFrom.value = '';
    dateTo.value = '';
    applyFilters();
};

// Formater la date
const formatDate = (date: string) => {
    return formatDateTime(date);
};

// Formater la durée
const formatDuration = (ms: number) => {
    if (ms < 1000) return `${ms}ms`;
    return `${(ms / 1000).toFixed(2)}s`;
};

// Copier dans le presse-papier
const copyToClipboard = (text: string) => {
    navigator.clipboard.writeText(text);
};

// Badge de résultat
const getResultBadge = (result: boolean) => {
    return result
        ? {
              color: 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300',
              icon: CheckCircle2,
              label: t('Valid'),
          }
        : {
              color: 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-300',
              icon: XCircle,
              label: t('Invalid'),
          };
};

// Icône de type
const getTypeIcon = (type: string, isPublic: boolean) => {
    if (isPublic) return Globe;
    switch (type) {
        case 'initial':
            return Clock;
        case 'manual':
            return User;
        default:
            return ShieldCheck;
    }
};
</script>

<template>
    <Head :title="$t('Verification History')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-6 p-6">
            <!-- Header -->
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight">
                        {{ $t('Verification History') }}
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        {{ $t('View all signature verifications performed') }}
                    </p>
                </div>
                <Button as-child>
                    <Link :href="verificationRoutes.create.url()">
                        <ShieldCheck class="mr-2 h-4 w-4" />
                        {{ $t('New Verification') }}
                    </Link>
                </Button>
            </div>

            <!-- Stats Cards -->
            <div class="grid gap-4 md:grid-cols-4">
                <Card>
                    <CardHeader
                        class="flex flex-row items-center justify-between space-y-0 pb-2"
                    >
                        <CardTitle class="text-sm font-medium">{{
                            $t('Total Verifications')
                        }}</CardTitle>
                        <ShieldCheck class="h-4 w-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent>
                        <div class="text-2xl font-bold">
                            {{ pagination?.total || verifications.length }}
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader
                        class="flex flex-row items-center justify-between space-y-0 pb-2"
                    >
                        <CardTitle class="text-sm font-medium">{{
                            $t('Valid')
                        }}</CardTitle>
                        <CheckCircle2 class="h-4 w-4 text-green-600" />
                    </CardHeader>
                    <CardContent>
                        <div class="text-2xl font-bold text-green-600">
                            {{ stats.valid }}
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader
                        class="flex flex-row items-center justify-between space-y-0 pb-2"
                    >
                        <CardTitle class="text-sm font-medium">{{
                            $t('Invalid')
                        }}</CardTitle>
                        <XCircle class="h-4 w-4 text-red-600" />
                    </CardHeader>
                    <CardContent>
                        <div class="text-2xl font-bold text-red-600">
                            {{ stats.invalid }}
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader
                        class="flex flex-row items-center justify-between space-y-0 pb-2"
                    >
                        <CardTitle class="text-sm font-medium">{{
                            $t('Public Verifications')
                        }}</CardTitle>
                        <Globe class="h-4 w-4 text-blue-600" />
                    </CardHeader>
                    <CardContent>
                        <div class="text-2xl font-bold text-blue-600">
                            {{ stats.public }}
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Filters Card -->
            <Card>
                <CardHeader>
                    <CardTitle>{{ $t('Filters') }}</CardTitle>
                    <CardDescription>
                        {{
                            $t('Filter verifications by result, type, or date')
                        }}
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <div class="grid gap-4 md:grid-cols-4">
                        <div class="space-y-2">
                            <Label>{{ $t('Search') }}</Label>
                            <div class="relative">
                                <Search
                                    class="absolute top-2.5 left-2 h-4 w-4 text-muted-foreground"
                                />
                                <Input
                                    v-model="search"
                                    :placeholder="$t('Search by file name...')"
                                    class="pl-8"
                                    @keyup.enter="applyFilters"
                                />
                            </div>
                        </div>

                        <div class="space-y-2">
                            <Label>{{ $t('Result') }}</Label>
                            <Select
                                v-model="resultFilter"
                                @update:model-value="applyFilters"
                            >
                                <SelectTrigger>
                                    <SelectValue
                                        :placeholder="$t('All results')"
                                    />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">{{
                                        $t('All results')
                                    }}</SelectItem>
                                    <SelectItem value="valid">{{
                                        $t('Valid only')
                                    }}</SelectItem>
                                    <SelectItem value="invalid">{{
                                        $t('Invalid only')
                                    }}</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div class="space-y-2">
                            <Label>{{ $t('Type') }}</Label>
                            <Select
                                v-model="typeFilter"
                                @update:model-value="applyFilters"
                            >
                                <SelectTrigger>
                                    <SelectValue
                                        :placeholder="$t('All types')"
                                    />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">{{
                                        $t('All types')
                                    }}</SelectItem>
                                    <SelectItem value="signature">{{
                                        $t('Signature')
                                    }}</SelectItem>
                                    <SelectItem value="hash">{{
                                        $t('Hash')
                                    }}</SelectItem>
                                    <SelectItem value="public">{{
                                        $t('Public')
                                    }}</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div class="space-y-2">
                            <Label>{{ $t('Date Range') }}</Label>
                            <div class="flex gap-2">
                                <Input
                                    v-model="dateFrom"
                                    type="date"
                                    class="flex-1"
                                    @change="applyFilters"
                                />
                                <Input
                                    v-model="dateTo"
                                    type="date"
                                    class="flex-1"
                                    @change="applyFilters"
                                />
                            </div>
                        </div>
                    </div>

                    <div class="mt-4 flex justify-end">
                        <Button variant="ghost" size="sm" @click="resetFilters">
                            {{ $t('Reset Filters') }}
                        </Button>
                    </div>
                </CardContent>
            </Card>

            <!-- Verifications Table -->
            <Card>
                <CardContent class="p-0">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{{
                                    $t('Document / Signer')
                                }}</TableHead>
                                <TableHead>{{ $t('Result') }}</TableHead>
                                <TableHead>{{ $t('Type') }}</TableHead>
                                <TableHead>{{ $t('Verified At') }}</TableHead>
                                <TableHead>{{ $t('Duration') }}</TableHead>
                                <TableHead>{{ $t('Verifier') }}</TableHead>
                                <TableHead class="text-right"
                                    >Actions</TableHead
                                >
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-if="verifications.length === 0">
                                <TableCell colspan="7" class="h-32 text-center">
                                    <div
                                        class="flex flex-col items-center justify-center text-muted-foreground"
                                    >
                                        <History
                                            class="mb-2 h-8 w-8 opacity-50"
                                        />
                                        <p>
                                            {{ $t('No verifications found') }}
                                        </p>
                                        <Button
                                            variant="link"
                                            as-child
                                            class="mt-2"
                                        >
                                            <Link
                                                :href="
                                                    verificationRoutes.create.url()
                                                "
                                            >
                                                {{
                                                    $t(
                                                        'Start your first verification',
                                                    )
                                                }}
                                            </Link>
                                        </Button>
                                    </div>
                                </TableCell>
                            </TableRow>

                            <TableRow
                                v-for="verif in verifications"
                                :key="verif.id"
                            >
                                <TableCell>
                                    <div class="flex flex-col">
                                        <div class="flex items-center gap-2">
                                            <FileText
                                                class="h-4 w-4 text-muted-foreground"
                                            />
                                            <span class="font-medium">{{
                                                verif.signature.file_name
                                            }}</span>
                                        </div>
                                        <span
                                            class="mt-1 text-xs text-muted-foreground"
                                        >
                                            {{
                                                $t('Signed by :name', {
                                                    name: verif.signature
                                                        .signer_name,
                                                })
                                            }}
                                        </span>
                                    </div>
                                </TableCell>

                                <TableCell>
                                    <Badge
                                        :class="
                                            getResultBadge(verif.result).color
                                        "
                                    >
                                        <component
                                            :is="
                                                getResultBadge(verif.result)
                                                    .icon
                                            "
                                            class="mr-1 h-3 w-3"
                                        />
                                        {{ getResultBadge(verif.result).label }}
                                    </Badge>
                                </TableCell>

                                <TableCell>
                                    <div class="flex items-center gap-2">
                                        <component
                                            :is="
                                                getTypeIcon(
                                                    verif.verification_type,
                                                    verif.is_public_verification,
                                                )
                                            "
                                            class="h-4 w-4"
                                            :class="{
                                                'text-blue-600':
                                                    verif.is_public_verification,
                                                'text-muted-foreground':
                                                    !verif.is_public_verification,
                                            }"
                                        />
                                        <span class="text-sm">
                                            {{
                                                verif.is_public_verification
                                                    ? $t('Public')
                                                    : verificationTypeLabel(
                                                          verif.verification_type,
                                                      )
                                            }}
                                        </span>
                                    </div>
                                </TableCell>

                                <TableCell>
                                    <TooltipProvider>
                                        <Tooltip>
                                            <TooltipTrigger>
                                                <span class="text-sm">{{
                                                    formatDate(
                                                        verif.verified_at,
                                                    )
                                                }}</span>
                                            </TooltipTrigger>
                                            <TooltipContent>
                                                <p>
                                                    {{
                                                        formatDateTime(
                                                            verif.verified_at,
                                                            {
                                                                dateStyle:
                                                                    'full',
                                                                timeStyle:
                                                                    'medium',
                                                            },
                                                        )
                                                    }}
                                                </p>
                                            </TooltipContent>
                                        </Tooltip>
                                    </TooltipProvider>
                                </TableCell>

                                <TableCell>
                                    <span class="font-mono text-sm">{{
                                        formatDuration(
                                            verif.verification_duration_ms,
                                        )
                                    }}</span>
                                </TableCell>

                                <TableCell>
                                    <div
                                        v-if="verif.verifier"
                                        class="flex items-center gap-1"
                                    >
                                        <User
                                            class="h-3 w-3 text-muted-foreground"
                                        />
                                        <span class="text-sm">{{
                                            verif.verifier.name
                                        }}</span>
                                    </div>
                                    <span
                                        v-else
                                        class="text-sm text-muted-foreground"
                                        >{{ $t('Anonymous') }}</span
                                    >
                                </TableCell>

                                <TableCell class="text-right">
                                    <DropdownMenu>
                                        <DropdownMenuTrigger as-child>
                                            <Button variant="ghost" size="icon">
                                                <MoreHorizontal
                                                    class="h-4 w-4"
                                                />
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end">
                                            <DropdownMenuLabel
                                                >Actions</DropdownMenuLabel
                                            >

                                            <DropdownMenuItem as-child>
                                                <Link
                                                    :href="
                                                        verificationRoutes.show.url(
                                                            verif.id,
                                                        )
                                                    "
                                                    class="flex items-center"
                                                >
                                                    <Eye class="mr-2 h-4 w-4" />
                                                    {{ $t('View Details') }}
                                                </Link>
                                            </DropdownMenuItem>

                                            <DropdownMenuItem as-child>
                                                <Link
                                                    :href="
                                                        signatureRoutes.show.url(
                                                            verif.signature.id,
                                                        )
                                                    "
                                                    class="flex items-center"
                                                >
                                                    <FileText
                                                        class="mr-2 h-4 w-4"
                                                    />
                                                    {{ $t('View Signature') }}
                                                </Link>
                                            </DropdownMenuItem>

                                            <DropdownMenuItem
                                                v-if="verif.token"
                                                @click="
                                                    copyToClipboard(
                                                        absoluteUrl(
                                                            verificationRoutes.public.url(
                                                                {
                                                                    query: {
                                                                        token: verif.token,
                                                                    },
                                                                },
                                                            ),
                                                        ),
                                                    )
                                                "
                                            >
                                                <Copy class="mr-2 h-4 w-4" />
                                                {{ $t('Copy Public Link') }}
                                            </DropdownMenuItem>

                                            <DropdownMenuSeparator />

                                            <DropdownMenuItem as-child>
                                                <Link
                                                    :href="
                                                        verificationRoutes.create.url(
                                                            {
                                                                query: {
                                                                    signature_id:
                                                                        verif
                                                                            .signature
                                                                            .id,
                                                                },
                                                            },
                                                        )
                                                    "
                                                    class="flex items-center"
                                                >
                                                    <ShieldCheck
                                                        class="mr-2 h-4 w-4"
                                                    />
                                                    {{ $t('Verify Again') }}
                                                </Link>
                                            </DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </CardContent>

                <CardFooter
                    v-if="pagination && pagination.last_page > 1"
                    class="px-6 py-4"
                >
                    <Pagination :pagination="pagination" />
                </CardFooter>
            </Card>
        </div>
    </AppLayout>
</template>

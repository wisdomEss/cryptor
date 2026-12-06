<!-- resources/js/pages/Dashboard.vue -->
<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    KeyRound,
    FileSignature,
    Shield,
    FileText,
    CheckCircle2,
    XCircle,
    Clock,
    AlertCircle,
    Activity,
    Eye,
    ArrowUpRight,
    ArrowDownRight,
    Fingerprint,
    Globe,
    History,
    Archive,
} from 'lucide-vue-next';
import { computed } from 'vue';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Progress } from '@/components/ui/progress';
import AppLayout from '@/layouts/AppLayout.vue';
import { t } from '@/lib/i18n';
import { formatDateTime, locale } from '@/lib/i18n';
import { dashboard } from '@/routes';
import keyRoutes from '@/routes/keys';
import signatureRoutes from '@/routes/signatures';
import { type BreadcrumbItem } from '@/types';

interface DashboardStats {
    totalKeys: number;
    activeKeys: number;
    defaultKey: {
        id: number;
        key_name: string;
        fingerprint: string;
    } | null;
    expiringKeys: number;
    totalSignatures: number;
    validSignatures: number;
    pendingSignatures: number;
    revokedSignatures: number;
    totalFiles: number;
    totalVerifications: number;
    successfulVerifications: number;
    publicVerifications: number;
    verificationSuccessRate: number;
}

interface RecentActivity {
    id: number;
    file_name: string;
    status: 'pending' | 'valid' | 'invalid' | 'revoked';
    signed_at: string;
    is_valid: boolean;
}

interface ChartData {
    month: string;
    total: number;
}

interface AlgorithmData {
    algorithm_used: string;
    total: number;
}

interface RecentFile {
    id: number;
    name: string;
    size: string;
    created_at: string;
    status: string;
}

const props = defineProps<{
    stats: DashboardStats;
    recentActivity: RecentActivity[];
    charts: {
        signaturesByMonth: ChartData[];
        verificationsByMonth: ChartData[];
        algorithms: AlgorithmData[];
    };
    recentFiles: RecentFile[];
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    {
        title: t('Dashboard'),
        href: dashboard.url(),
    },
]);

const formatNumber = (num: number) => {
    return new Intl.NumberFormat(locale.value || undefined).format(num);
};

const getStatusBadge = (status: string) => {
    switch (status) {
        case 'valid':
            return {
                color: 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300',
                icon: CheckCircle2,
                label: t('Valid'),
            };
        case 'pending':
            return {
                color: 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-300',
                icon: Clock,
                label: t('Pending'),
            };
        case 'invalid':
            return {
                color: 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-300',
                icon: XCircle,
                label: t('Invalid'),
            };
        case 'revoked':
            return {
                color: 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300',
                icon: Archive,
                label: t('Revoked'),
            };
        default:
            return {
                color: 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300',
                icon: AlertCircle,
                label: t('Unknown'),
            };
    }
};

const getAlgorithmColor = (algorithm: string) => {
    const colors: Record<string, string> = {
        rsa: 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-300',
        ecdsa: 'bg-purple-100 text-purple-800 dark:bg-purple-900 dark:text-purple-300',
    };
    return (
        colors[algorithm.toLowerCase()] ||
        'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300'
    );
};

// Calculer les pourcentages pour les graphiques
const signatureTrend = computed(() => {
    const data = props.charts.signaturesByMonth;
    if (data.length < 2) return 0;
    const last = data[data.length - 1].total;
    const previous = data[data.length - 2].total;
    return previous > 0 ? Math.round(((last - previous) / previous) * 100) : 0;
});

const verificationTrend = computed(() => {
    const data = props.charts.verificationsByMonth;
    if (data.length < 2) return 0;
    const last = data[data.length - 1].total;
    const previous = data[data.length - 2].total;
    return previous > 0 ? Math.round(((last - previous) / previous) * 100) : 0;
});

// Couleurs pour les graphiques
const chartColors = [
    'bg-blue-500',
    'bg-purple-500',
    'bg-green-500',
    'bg-yellow-500',
    'bg-red-500',
    'bg-indigo-500',
];
</script>

<template>
    <Head :title="$t('Dashboard')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-6 p-6">
            <!-- Header avec bienvenue -->
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight">
                        {{ $t('Welcome back!') }}
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        {{
                            $t(
                                "Here's an overview of your digital signature activity",
                            )
                        }}
                    </p>
                </div>
                <div class="flex gap-2">
                    <Button variant="outline" as-child>
                        <Link :href="keyRoutes.create.url()">
                            <KeyRound class="mr-2 h-4 w-4" />
                            {{ $t('New Key') }}
                        </Link>
                    </Button>
                    <Button as-child>
                        <Link :href="signatureRoutes.create.url()">
                            <FileSignature class="mr-2 h-4 w-4" />
                            {{ $t('Sign Document') }}
                        </Link>
                    </Button>
                </div>
            </div>

            <!-- Cartes de statistiques principales -->
            <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                <!-- Signatures -->
                <Card>
                    <CardHeader
                        class="flex flex-row items-center justify-between space-y-0 pb-2"
                    >
                        <CardTitle class="text-sm font-medium">{{
                            $t('Total Signatures')
                        }}</CardTitle>
                        <FileSignature class="h-4 w-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent>
                        <div class="text-2xl font-bold">
                            {{ formatNumber(stats.totalSignatures) }}
                        </div>
                        <div class="mt-1 flex items-center gap-2">
                            <Badge
                                class="bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300"
                                >+{{
                                    $t(':count valid', {
                                        count: stats.validSignatures,
                                    })
                                }}</Badge
                            >
                            <Badge
                                class="bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-300"
                                >{{
                                    $t(':count pending', {
                                        count: stats.pendingSignatures,
                                    })
                                }}</Badge
                            >
                        </div>
                        <div
                            class="mt-2 flex items-center gap-1 text-xs text-muted-foreground"
                        >
                            <Activity class="h-3 w-3" />
                            <span>{{
                                $t(':count revoked', {
                                    count: stats.revokedSignatures,
                                })
                            }}</span>
                        </div>
                    </CardContent>
                </Card>

                <!-- Clés -->
                <Card>
                    <CardHeader
                        class="flex flex-row items-center justify-between space-y-0 pb-2"
                    >
                        <CardTitle class="text-sm font-medium">{{
                            $t('Active Keys')
                        }}</CardTitle>
                        <KeyRound class="h-4 w-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent>
                        <div class="text-2xl font-bold">
                            {{ stats.activeKeys }}/{{ stats.totalKeys }}
                        </div>
                        <div class="mt-1 flex items-center gap-2">
                            <Badge
                                v-if="stats.defaultKey"
                                variant="outline"
                                class="text-xs"
                            >
                                <Fingerprint class="mr-1 h-3 w-3" />
                                {{ stats.defaultKey.key_name }}
                            </Badge>
                            <Badge
                                v-if="stats.expiringKeys > 0"
                                class="bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-300"
                            >
                                {{
                                    $t(':count expiring', {
                                        count: stats.expiringKeys,
                                    })
                                }}
                            </Badge>
                        </div>
                        <Progress
                            :model-value="
                                (stats.activeKeys / stats.totalKeys) * 100
                            "
                            class="mt-2 h-1"
                        />
                    </CardContent>
                </Card>

                <!-- Vérifications -->
                <Card>
                    <CardHeader
                        class="flex flex-row items-center justify-between space-y-0 pb-2"
                    >
                        <CardTitle class="text-sm font-medium">{{
                            $t('Verifications')
                        }}</CardTitle>
                        <Shield class="h-4 w-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent>
                        <div class="text-2xl font-bold">
                            {{ formatNumber(stats.totalVerifications) }}
                        </div>
                        <div class="mt-1 flex items-center gap-2">
                            <Badge
                                class="bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300"
                                >{{
                                    $t(':rate% success', {
                                        rate: stats.verificationSuccessRate,
                                    })
                                }}</Badge
                            >
                            <Badge
                                v-if="stats.publicVerifications > 0"
                                variant="outline"
                            >
                                <Globe class="mr-1 h-3 w-3" />
                                {{
                                    $t(':count public', {
                                        count: stats.publicVerifications,
                                    })
                                }}
                            </Badge>
                        </div>
                        <Progress
                            :model-value="stats.verificationSuccessRate"
                            class="mt-2 h-1"
                        />
                    </CardContent>
                </Card>

                <!-- Documents -->
                <Card>
                    <CardHeader
                        class="flex flex-row items-center justify-between space-y-0 pb-2"
                    >
                        <CardTitle class="text-sm font-medium">{{
                            $t('Documents')
                        }}</CardTitle>
                        <FileText class="h-4 w-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent>
                        <div class="text-2xl font-bold">
                            {{ formatNumber(stats.totalFiles) }}
                        </div>
                        <p class="mt-1 text-xs text-muted-foreground">
                            {{ $t('Files uploaded for signing') }}
                        </p>
                    </CardContent>
                </Card>
            </div>

            <!-- Graphiques et tendances -->
            <div class="grid gap-4 md:grid-cols-2">
                <!-- Graphique des signatures par mois -->
                <Card>
                    <CardHeader>
                        <div class="flex items-center justify-between">
                            <CardTitle class="text-sm font-medium">{{
                                $t('Signature Activity')
                            }}</CardTitle>
                            <Badge
                                :class="
                                    signatureTrend >= 0
                                        ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300'
                                        : 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-300'
                                "
                            >
                                <component
                                    :is="
                                        signatureTrend >= 0
                                            ? ArrowUpRight
                                            : ArrowDownRight
                                    "
                                    class="mr-1 h-3 w-3"
                                />
                                {{ Math.abs(signatureTrend) }}%
                            </Badge>
                        </div>
                        <CardDescription>{{
                            $t('Last 6 months')
                        }}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div class="flex h-[200px] items-end gap-2">
                            <div
                                v-for="(
                                    item, index
                                ) in charts.signaturesByMonth"
                                :key="index"
                                class="flex flex-1 flex-col items-center gap-2"
                            >
                                <div
                                    class="w-full rounded-t bg-primary/20 transition-all duration-500 hover:bg-primary/30"
                                    :style="{
                                        height: `${(item.total / Math.max(...charts.signaturesByMonth.map((d) => d.total), 1)) * 150}px`,
                                    }"
                                >
                                    <div
                                        class="w-full rounded-t bg-primary transition-all"
                                        :style="{
                                            height: `${(item.total / Math.max(...charts.signaturesByMonth.map((d) => d.total), 1)) * 150}px`,
                                        }"
                                    ></div>
                                </div>
                                <span class="text-xs text-muted-foreground">{{
                                    formatDateTime(
                                        `${item.month}-01T00:00:00`,
                                        { month: 'short' },
                                    )
                                }}</span>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <!-- Graphique des vérifications par mois -->
                <Card>
                    <CardHeader>
                        <div class="flex items-center justify-between">
                            <CardTitle class="text-sm font-medium">{{
                                $t('Verification Activity')
                            }}</CardTitle>
                            <Badge
                                :class="
                                    verificationTrend >= 0
                                        ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300'
                                        : 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-300'
                                "
                            >
                                <component
                                    :is="
                                        verificationTrend >= 0
                                            ? ArrowUpRight
                                            : ArrowDownRight
                                    "
                                    class="mr-1 h-3 w-3"
                                />
                                {{ Math.abs(verificationTrend) }}%
                            </Badge>
                        </div>
                        <CardDescription>{{
                            $t('Last 6 months')
                        }}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div class="flex h-[200px] items-end gap-2">
                            <div
                                v-for="(
                                    item, index
                                ) in charts.verificationsByMonth"
                                :key="index"
                                class="flex flex-1 flex-col items-center gap-2"
                            >
                                <div
                                    class="w-full rounded-t bg-purple-500/20 transition-all duration-500 hover:bg-purple-500/30"
                                    :style="{
                                        height: `${(item.total / Math.max(...charts.verificationsByMonth.map((d) => d.total), 1)) * 150}px`,
                                    }"
                                >
                                    <div
                                        class="w-full rounded-t bg-purple-500 transition-all"
                                        :style="{
                                            height: `${(item.total / Math.max(...charts.verificationsByMonth.map((d) => d.total), 1)) * 150}px`,
                                        }"
                                    ></div>
                                </div>
                                <span class="text-xs text-muted-foreground">{{
                                    formatDateTime(
                                        `${item.month}-01T00:00:00`,
                                        { month: 'short' },
                                    )
                                }}</span>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Section inférieure : Activité récente et répartition -->
            <div class="grid gap-4 md:grid-cols-3">
                <!-- Activité récente -->
                <Card class="md:col-span-2">
                    <CardHeader>
                        <CardTitle class="text-sm font-medium">{{
                            $t('Recent Activity')
                        }}</CardTitle>
                        <CardDescription>{{
                            $t('Your latest signatures and verifications')
                        }}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div class="space-y-4">
                            <div
                                v-for="activity in recentActivity"
                                :key="activity.id"
                                class="flex items-center justify-between rounded-lg p-2 transition-colors hover:bg-muted/50"
                            >
                                <div class="flex items-center gap-3">
                                    <div class="rounded-full bg-primary/10 p-2">
                                        <component
                                            :is="
                                                getStatusBadge(activity.status)
                                                    .icon
                                            "
                                            class="h-4 w-4"
                                            :class="{
                                                'text-green-600':
                                                    activity.status === 'valid',
                                                'text-yellow-600':
                                                    activity.status ===
                                                    'pending',
                                                'text-red-600':
                                                    activity.status ===
                                                        'invalid' ||
                                                    activity.status ===
                                                        'revoked',
                                            }"
                                        />
                                    </div>
                                    <div>
                                        <p class="text-sm font-medium">
                                            {{ activity.file_name }}
                                        </p>
                                        <div
                                            class="mt-1 flex items-center gap-2"
                                        >
                                            <Badge
                                                :class="
                                                    getStatusBadge(
                                                        activity.status,
                                                    ).color
                                                "
                                                class="text-xs"
                                            >
                                                {{ activity.status }}
                                            </Badge>
                                            <span
                                                class="text-xs text-muted-foreground"
                                                >{{ activity.signed_at }}</span
                                            >
                                        </div>
                                    </div>
                                </div>
                                <Button variant="ghost" size="icon" as-child>
                                    <Link
                                        :href="
                                            signatureRoutes.show.url(
                                                activity.id,
                                            )
                                        "
                                    >
                                        <Eye class="h-4 w-4" />
                                    </Link>
                                </Button>
                            </div>

                            <div
                                v-if="recentActivity.length === 0"
                                class="py-6 text-center text-muted-foreground"
                            >
                                <FileSignature
                                    class="mx-auto mb-2 h-8 w-8 opacity-50"
                                />
                                <p>{{ $t('No recent activity') }}</p>
                                <Button variant="link" as-child class="mt-2">
                                    <Link
                                        :href="signatureRoutes.create.url()"
                                        >{{
                                            $t('Sign your first document')
                                        }}</Link
                                    >
                                </Button>
                            </div>
                        </div>
                    </CardContent>
                    <CardFooter>
                        <Button variant="outline" class="w-full" as-child>
                            <Link :href="signatureRoutes.index.url()">
                                <History class="mr-2 h-4 w-4" />
                                {{ $t('View All Signatures') }}
                            </Link>
                        </Button>
                    </CardFooter>
                </Card>

                <!-- Répartition des algorithmes et fichiers récents -->
                <div class="space-y-4">
                    <!-- Répartition des algorithmes -->
                    <Card>
                        <CardHeader>
                            <CardTitle class="text-sm font-medium">{{
                                $t('Key Algorithms')
                            }}</CardTitle>
                            <CardDescription>{{
                                $t('Distribution by algorithm type')
                            }}</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div class="space-y-3">
                                <div
                                    v-for="(algo, index) in charts.algorithms"
                                    :key="algo.algorithm_used"
                                    class="space-y-1"
                                >
                                    <div
                                        class="flex items-center justify-between text-sm"
                                    >
                                        <Badge
                                            :class="
                                                getAlgorithmColor(
                                                    algo.algorithm_used,
                                                )
                                            "
                                        >
                                            {{ algo.algorithm_used }}
                                        </Badge>
                                        <span class="font-medium">{{
                                            algo.total
                                        }}</span>
                                    </div>
                                    <Progress
                                        :model-value="
                                            (algo.total /
                                                charts.algorithms.reduce(
                                                    (acc, a) => acc + a.total,
                                                    0,
                                                )) *
                                            100
                                        "
                                        class="h-1.5"
                                        :class="
                                            chartColors[
                                                index % chartColors.length
                                            ]
                                        "
                                    />
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <!-- Fichiers récents -->
                    <Card>
                        <CardHeader>
                            <CardTitle class="text-sm font-medium">{{
                                $t('Recent Files')
                            }}</CardTitle>
                            <CardDescription>{{
                                $t('Latest uploaded documents')
                            }}</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div class="space-y-2">
                                <div
                                    v-for="file in recentFiles"
                                    :key="file.id"
                                    class="flex items-center justify-between rounded-lg p-2 hover:bg-muted/50"
                                >
                                    <div class="flex items-center gap-2">
                                        <FileText
                                            class="h-4 w-4 text-muted-foreground"
                                        />
                                        <div>
                                            <p
                                                class="max-w-[120px] truncate text-sm font-medium"
                                            >
                                                {{ file.name }}
                                            </p>
                                            <p
                                                class="text-xs text-muted-foreground"
                                            >
                                                {{ file.size }} •
                                                {{ file.created_at }}
                                            </p>
                                        </div>
                                    </div>
                                    <Badge variant="outline" class="text-xs">
                                        {{ file.status }}
                                    </Badge>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>

            <!-- Alertes et notifications -->
            <div
                v-if="stats.expiringKeys > 0 || stats.pendingSignatures > 0"
                class="grid gap-4 md:grid-cols-2"
            >
                <!-- Alertes pour clés expirantes -->
                <Alert
                    v-if="stats.expiringKeys > 0"
                    class="border-yellow-500/50 bg-yellow-50 dark:bg-yellow-950/20"
                >
                    <AlertCircle class="h-4 w-4 text-yellow-600" />
                    <AlertTitle>{{ $t('Keys Expiring Soon') }}</AlertTitle>
                    <AlertDescription>
                        {{
                            $tc(
                                'You have :count key expiring within 30 days.|You have :count keys expiring within 30 days.',
                                stats.expiringKeys,
                            )
                        }}
                        <Button
                            variant="link"
                            class="h-auto p-0 font-normal"
                            as-child
                        >
                            <Link :href="keyRoutes.index.url()">{{
                                $t('Review now →')
                            }}</Link>
                        </Button>
                    </AlertDescription>
                </Alert>

                <!-- Alertes pour signatures en attente -->
                <Alert
                    v-if="stats.pendingSignatures > 0"
                    class="border-blue-500/50 bg-blue-50 dark:bg-blue-950/20"
                >
                    <Clock class="h-4 w-4 text-blue-600" />
                    <AlertTitle>{{ $t('Pending Signatures') }}</AlertTitle>
                    <AlertDescription>
                        {{
                            $tc(
                                'You have :count signature waiting for validation.|You have :count signatures waiting for validation.',
                                stats.pendingSignatures,
                            )
                        }}
                        <Button
                            variant="link"
                            class="h-auto p-0 font-normal"
                            as-child
                        >
                            <Link :href="signatureRoutes.pending.url()">{{
                                $t('View pending →')
                            }}</Link>
                        </Button>
                    </AlertDescription>
                </Alert>
            </div>
        </div>
    </AppLayout>
</template>

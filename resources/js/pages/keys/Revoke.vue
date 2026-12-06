<!-- resources/js/pages/keys/Revoke.vue -->
<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Ban, Copy, Eye, KeyRound } from 'lucide-vue-next';
import { computed } from 'vue';

import Pagination, { type PaginationMeta } from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime, t } from '@/lib/i18n';
import { dashboard } from '@/routes';
import keyRoutes from '@/routes/keys';
import { type BreadcrumbItem } from '@/types';

interface RevokedKey {
    id: number;
    key_name: string;
    algorithm_used: string;
    key_size: number;
    revoked_at?: string;
    fingerprint: string;
}

const props = defineProps<{
    keys: RevokedKey[];
    pagination?: PaginationMeta | null;
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: t('Dashboard'), href: dashboard.url() },
    { title: t('My Keys'), href: keyRoutes.index.url() },
    { title: t('Revoked'), href: keyRoutes.revoked.url() },
]);

const copyToClipboard = (text: string) => {
    navigator.clipboard.writeText(text);
};
</script>

<template>
    <Head :title="$t('Revoked Keys')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-6 p-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight">
                    {{ $t('Revoked Keys') }}
                </h1>
                <p class="text-sm text-muted-foreground">
                    {{
                        $t(
                            'Keys that have been revoked and can no longer be used to sign documents',
                        )
                    }}
                </p>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle>{{ $t('Revoked Keys') }}</CardTitle>
                    <CardDescription>
                        {{
                            $tc(
                                ':count key revoked|:count keys revoked',
                                props.pagination?.total ?? keys.length,
                            )
                        }}
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{{
                                    $t('Name / Fingerprint')
                                }}</TableHead>
                                <TableHead>{{ $t('Algorithm') }}</TableHead>
                                <TableHead>{{ $t('Revoked at') }}</TableHead>
                                <TableHead class="text-right"
                                    >Actions</TableHead
                                >
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-if="keys.length === 0">
                                <TableCell colspan="4" class="h-32 text-center">
                                    <div
                                        class="flex flex-col items-center justify-center text-muted-foreground"
                                    >
                                        <Ban class="mb-2 h-8 w-8 opacity-50" />
                                        <p>{{ $t('No revoked keys') }}</p>
                                    </div>
                                </TableCell>
                            </TableRow>

                            <TableRow v-for="key in keys" :key="key.id">
                                <TableCell>
                                    <div class="flex flex-col">
                                        <span class="font-medium">{{
                                            key.key_name
                                        }}</span>
                                        <div
                                            class="mt-1 flex items-center gap-1"
                                        >
                                            <span
                                                class="font-mono text-xs text-muted-foreground"
                                            >
                                                {{ key.fingerprint }}
                                            </span>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                class="h-5 w-5"
                                                @click="
                                                    copyToClipboard(
                                                        key.fingerprint,
                                                    )
                                                "
                                            >
                                                <Copy class="h-3 w-3" />
                                            </Button>
                                        </div>
                                    </div>
                                </TableCell>

                                <TableCell>
                                    <Badge variant="outline">
                                        <KeyRound class="mr-1 h-3 w-3" />
                                        {{ key.algorithm_used.toUpperCase() }}
                                        {{ key.key_size }}
                                    </Badge>
                                </TableCell>

                                <TableCell>
                                    <span class="text-sm text-muted-foreground">
                                        {{
                                            formatDateTime(key.revoked_at) ||
                                            $t('Unknown')
                                        }}
                                    </span>
                                </TableCell>

                                <TableCell class="text-right">
                                    <Button variant="ghost" size="sm" as-child>
                                        <Link
                                            :href="keyRoutes.show.url(key.id)"
                                        >
                                            <Eye class="mr-2 h-4 w-4" />
                                            {{ $t('View') }}
                                        </Link>
                                    </Button>
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>

                    <Pagination :pagination="pagination" />
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>

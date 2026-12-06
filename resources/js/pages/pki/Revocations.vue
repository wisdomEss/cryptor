<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Download, FileJson, Search, ShieldOff, X } from 'lucide-vue-next';
import { ref } from 'vue';

import Pagination, { type PaginationMeta } from '@/components/Pagination.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { formatDateTime } from '@/lib/i18n';
import pkiRoutes from '@/routes/pki';
import verificationRoutes from '@/routes/verifications';

/**
 * Liste de révocation de l'autorité, lisible par un humain.
 * Mêmes données que /pki/revocations.json (numéro de série et date, jamais le motif).
 */
const props = defineProps<{
    issuer: string;
    generatedAt: string;
    revoked: { serial: string; revoked_at: string | null }[];
    pagination: PaginationMeta;
    filters: { serial: string };
}>();

const serial = ref(props.filters.serial);

const search = () => {
    router.get(
        pkiRoutes.revocationsPage.url(),
        serial.value.trim() ? { serial: serial.value.trim() } : {},
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

const reset = () => {
    serial.value = '';
    search();
};

/** Numéro de série en paires d'octets (AB:CD:...), comme l'affichent les outils X.509. */
const pretty = (hex: string) => hex.match(/.{1,2}/g)?.join(':') ?? hex;
</script>

<template>
    <Head :title="$t('Certificate revocation list')" />

    <PublicLayout>
        <div class="mx-auto max-w-4xl space-y-6">
            <div class="text-center">
                <div
                    class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-full bg-muted"
                >
                    <ShieldOff class="h-7 w-7" />
                </div>
                <h1 class="text-3xl font-bold tracking-tight">
                    {{ $t('Certificate revocation list') }}
                </h1>
                <p class="mt-2 text-muted-foreground">
                    {{
                        $t(
                            'Certificates revoked by the authority. A signature made with a revoked certificate must no longer be trusted. Revocation reasons are never published.',
                        )
                    }}
                </p>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle>{{ issuer }}</CardTitle>
                    <CardDescription>
                        {{
                            $t('Updated on :date', {
                                date: formatDateTime(generatedAt),
                            })
                        }}
                        ·
                        {{
                            $tc(
                                ':count revoked certificate|:count revoked certificates',
                                pagination.total,
                            )
                        }}
                    </CardDescription>
                </CardHeader>
                <CardContent class="flex flex-wrap gap-2">
                    <Button variant="outline" size="sm" as-child>
                        <a :href="pkiRoutes.ca.url()">
                            <Download class="mr-2 h-4 w-4" />
                            {{ $t('Authority certificate (.crt)') }}
                        </a>
                    </Button>
                    <Button variant="outline" size="sm" as-child>
                        <a :href="pkiRoutes.revocations.url()">
                            <FileJson class="mr-2 h-4 w-4" />
                            {{ $t('Signed list (JSON, for automated tools)') }}
                        </a>
                    </Button>
                    <Button variant="ghost" size="sm" as-child>
                        <Link :href="verificationRoutes.public.url()">
                            {{ $t('Verify a document') }}
                        </Link>
                    </Button>
                </CardContent>
            </Card>

            <form class="flex gap-2" @submit.prevent="search">
                <div class="relative flex-1">
                    <Search
                        class="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        v-model="serial"
                        class="pl-9 font-mono"
                        :placeholder="$t('Search by serial number')"
                        :aria-label="$t('Search by serial number')"
                    />
                </div>
                <Button type="submit">{{ $t('Search') }}</Button>
                <Button
                    v-if="filters.serial"
                    type="button"
                    variant="ghost"
                    :aria-label="$t('Reset Filters')"
                    @click="reset"
                >
                    <X class="h-4 w-4" />
                </Button>
            </form>

            <Card>
                <CardContent class="p-0">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{{ $t('Serial number') }}</TableHead>
                                <TableHead class="text-right">{{
                                    $t('Revoked at')
                                }}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-if="revoked.length === 0">
                                <TableCell
                                    colspan="2"
                                    class="py-10 text-center text-muted-foreground"
                                >
                                    {{
                                        filters.serial
                                            ? $t(
                                                  'No revoked certificate matches this serial number.',
                                              )
                                            : $t(
                                                  'No certificate has been revoked.',
                                              )
                                    }}
                                </TableCell>
                            </TableRow>
                            <TableRow
                                v-for="item in revoked"
                                :key="item.serial"
                            >
                                <TableCell class="font-mono text-xs break-all">
                                    {{ pretty(item.serial) }}
                                </TableCell>
                                <TableCell
                                    class="text-right text-sm whitespace-nowrap"
                                >
                                    {{
                                        formatDateTime(item.revoked_at) ||
                                        $t('Unknown')
                                    }}
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>

            <Pagination :pagination="pagination" />
        </div>
    </PublicLayout>
</template>

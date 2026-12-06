<!-- resources/js/pages/Keys/Show.vue -->
<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    Calendar,
    AlertCircle,
    ChevronLeft,
    Download,
    Copy,
    CheckCircle2,
    XCircle,
    Star,
    Clock,
    FileText,
    Lock,
    Ban,
    Trash2,
    MoreHorizontal,
    QrCode,
    AlertTriangle,
    Eye,
    EyeOff,
    FileKey,
    History,
} from 'lucide-vue-next';
import { reactive, ref, computed } from 'vue';

import InputError from '@/components/InputError.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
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
import { Separator } from '@/components/ui/separator';
import { Textarea } from '@/components/ui/textarea';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { usePostDownload } from '@/composables/usePostDownload';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime, t, tc } from '@/lib/i18n';
import { dashboard } from '@/routes';
import keyRoutes from '@/routes/keys';
import { type BreadcrumbItem } from '@/types';

interface KeyDetails {
    id: number;
    key_name: string;
    algorithm_used: string;
    key_size: number;
    key_identifier: string;
    is_default: boolean;
    is_active: boolean;
    is_revoked: boolean;
    public_key: string;
    valid_from?: string;
    valid_to?: string;
    created_at: string;
    updated_at: string;
    last_used?: string;
    revoked_at?: string;
    revoked_reason?: string;
    certificate_data?: string;
    certificate_issuer?: string;
    fingerprint: string;
    signatures_count: number;
}

const props = defineProps<{
    keyData: KeyDetails;
}>();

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
        title: props.keyData.key_name,
        href: keyRoutes.show.url(props.keyData.id),
    },
]);

// État local
const showPublicKey = ref(false);
const showRevokeDialog = ref(false);
const showDeleteDialog = ref(false);
const showPasswordDialog = ref(false);

// Formulaire de révocation
const revokeForm = useForm({
    reason: '',
});

// Sauvegarde chiffrée (.p12) : mot de passe du compte + phrase secrète du fichier
const backup = usePostDownload();
const backupForm = reactive({
    password: '',
    passphrase: '',
    passphrase_confirmation: '',
});

const copyToClipboard = (text: string) => {
    navigator.clipboard.writeText(text);
};

const getAlgorithmColor = (algorithm: string) => {
    const colors = {
        rsa: 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-300',
        ecdsa: 'bg-purple-100 text-purple-800 dark:bg-purple-900 dark:text-purple-300',
        ed25519:
            'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300',
    };
    return (
        colors[algorithm.toLowerCase() as keyof typeof colors] ||
        'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300'
    );
};

const getStatusBadge = () => {
    const key = props.keyData;
    if (key.is_revoked) {
        return {
            color: 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-300',
            label: t('Revoked'),
            icon: Ban,
        };
    }
    if (!key.is_active) {
        return {
            color: 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300',
            label: t('Inactive'),
            icon: XCircle,
        };
    }
    if (key.valid_to && new Date(key.valid_to) < new Date()) {
        return {
            color: 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-300',
            label: t('Expired'),
            icon: AlertCircle,
        };
    }
    return {
        color: 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300',
        label: t('Active'),
        icon: CheckCircle2,
    };
};

const getValidityStatus = () => {
    const key = props.keyData;
    if (!key.valid_from && !key.valid_to)
        return { label: t('Never expires'), color: 'text-muted-foreground' };

    const now = new Date();
    const validFrom = key.valid_from ? new Date(key.valid_from) : null;
    const validTo = key.valid_to ? new Date(key.valid_to) : null;

    if (validFrom && validFrom > now) {
        return {
            label: t('Not yet valid'),
            color: 'text-yellow-600 dark:text-yellow-500',
        };
    }
    if (validTo && validTo < now) {
        return { label: t('Expired'), color: 'text-red-600 dark:text-red-500' };
    }
    if (validTo) {
        const daysLeft = Math.ceil(
            (validTo.getTime() - now.getTime()) / (1000 * 3600 * 24),
        );
        if (daysLeft < 30) {
            return {
                label: tc(
                    'Expires in :count day|Expires in :count days',
                    daysLeft,
                ),
                color: 'text-yellow-600 dark:text-yellow-500',
            };
        }
        return {
            label: t('Valid until :date', {
                date: formatDateTime(key.valid_to, { dateStyle: 'medium' }),
            }),
            color: 'text-green-600 dark:text-green-500',
        };
    }
    return { label: t('Valid'), color: 'text-green-600 dark:text-green-500' };
};

const handleRevoke = () => {
    revokeForm.post(keyRoutes.revoke.url(props.keyData.id), {
        onSuccess: () => {
            showRevokeDialog.value = false;
            revokeForm.reset();
        },
    });
};

const handleDelete = () => {
    useForm({}).delete(keyRoutes.destroy.url(props.keyData.id), {
        onSuccess: () => {
            showDeleteDialog.value = false;
        },
    });
};

const handleSetDefault = () => {
    useForm({}).post(keyRoutes.setDefault.url(props.keyData.id));
};

const handleActivate = () => {
    useForm({}).post(keyRoutes.activate.url(props.keyData.id));
};

const handleDeactivate = () => {
    useForm({}).post(keyRoutes.deactivate.url(props.keyData.id));
};

const handleExportBackup = async () => {
    const ok = await backup.submit(
        keyRoutes.export.backup.url(props.keyData.id),
        backupForm,
        'key-backup.p12',
    );

    if (ok) {
        showPasswordDialog.value = false;
        backupForm.password = '';
        backupForm.passphrase = '';
        backupForm.passphrase_confirmation = '';
    }
};

const status = getStatusBadge();
const validityStatus = getValidityStatus();
</script>

<template>
    <Head :title="keyData.key_name" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-6 p-6">
            <!-- Header avec navigation -->
            <div class="flex items-start justify-between">
                <div class="flex items-center gap-4">
                    <Button variant="ghost" size="icon" as-child>
                        <Link :href="keyRoutes.index.url()">
                            <ChevronLeft class="h-4 w-4" />
                        </Link>
                    </Button>
                    <div>
                        <div class="flex items-center gap-3">
                            <h1 class="text-2xl font-bold tracking-tight">
                                {{ keyData.key_name }}
                            </h1>
                            <Badge :class="status.color" class="capitalize">
                                <component
                                    :is="status.icon"
                                    class="mr-1 h-3 w-3"
                                />
                                {{ status.label }}
                            </Badge>
                            <Badge
                                v-if="keyData.is_default"
                                variant="outline"
                                class="bg-yellow-50 dark:bg-yellow-950"
                            >
                                <Star class="mr-1 h-3 w-3 fill-yellow-500" />
                                {{ $t('Default') }}
                            </Badge>
                        </div>
                        <div class="mt-1 flex items-center gap-2">
                            <span
                                class="min-w-0 font-mono text-sm break-all text-muted-foreground"
                            >
                                {{ keyData.fingerprint }}
                            </span>
                            <TooltipProvider>
                                <Tooltip>
                                    <TooltipTrigger as-child>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            class="h-6 w-6"
                                            @click="
                                                copyToClipboard(
                                                    keyData.fingerprint,
                                                )
                                            "
                                        >
                                            <Copy class="h-3 w-3" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent>
                                        {{ $t('Copy fingerprint') }}
                                    </TooltipContent>
                                </Tooltip>
                            </TooltipProvider>
                        </div>
                    </div>
                </div>

                <!-- Actions dropdown -->
                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <Button variant="outline">
                            <MoreHorizontal class="mr-2 h-4 w-4" />
                            Actions
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="w-56">
                        <DropdownMenuLabel>{{
                            $t('Key Actions')
                        }}</DropdownMenuLabel>

                        <DropdownMenuItem
                            v-if="!keyData.is_default"
                            @click="handleSetDefault"
                        >
                            <Star class="mr-2 h-4 w-4" />
                            {{ $t('Set as Default') }}
                        </DropdownMenuItem>

                        <DropdownMenuSeparator />

                        <!-- Download submenu -->
                        <DropdownMenuItem as-child>
                            <Link
                                :href="keyRoutes.download.url(keyData.id)"
                                class="flex items-center"
                            >
                                <Download class="mr-2 h-4 w-4" />
                                {{ $t('Download Public Key') }}
                            </Link>
                        </DropdownMenuItem>

                        <DropdownMenuItem @click="showPasswordDialog = true">
                            <Lock class="mr-2 h-4 w-4" />
                            {{ $t('Export encrypted backup (.p12)') }}
                        </DropdownMenuItem>

                        <DropdownMenuSeparator />

                        <!-- Export submenu -->
                        <DropdownMenuItem as-child>
                            <Link
                                :href="keyRoutes.export.pem.url(keyData.id)"
                                class="flex items-center"
                            >
                                <FileKey class="mr-2 h-4 w-4" />
                                {{ $t('Export as PEM') }}
                            </Link>
                        </DropdownMenuItem>

                        <DropdownMenuItem
                            v-if="keyData.algorithm_used === 'rsa'"
                            as-child
                        >
                            <Link
                                :href="keyRoutes.export.ssh.url(keyData.id)"
                                class="flex items-center"
                            >
                                <QrCode class="mr-2 h-4 w-4" />
                                {{ $t('Export as SSH') }}
                            </Link>
                        </DropdownMenuItem>

                        <DropdownMenuSeparator />

                        <!-- Status management -->
                        <DropdownMenuItem
                            v-if="!keyData.is_revoked && keyData.is_active"
                            @click="handleDeactivate"
                        >
                            <XCircle class="mr-2 h-4 w-4" />
                            {{ $t('Deactivate') }}
                        </DropdownMenuItem>

                        <DropdownMenuItem
                            v-if="!keyData.is_revoked && !keyData.is_active"
                            @click="handleActivate"
                        >
                            <CheckCircle2 class="mr-2 h-4 w-4" />
                            {{ $t('Activate') }}
                        </DropdownMenuItem>

                        <DropdownMenuItem
                            v-if="!keyData.is_revoked && !keyData.is_default"
                            class="text-red-600 dark:text-red-400"
                            @click="showRevokeDialog = true"
                        >
                            <Ban class="mr-2 h-4 w-4" />
                            {{ $t('Revoke Key') }}
                        </DropdownMenuItem>

                        <DropdownMenuSeparator />

                        <!-- Suppression réservée à une clé jamais utilisée et non révoquée
                             (sinon ses signatures et sa révocation disparaîtraient) -->
                        <DropdownMenuItem
                            v-if="
                                !keyData.is_default &&
                                !keyData.is_revoked &&
                                keyData.signatures_count === 0
                            "
                            class="text-red-600 dark:text-red-400"
                            @click="showDeleteDialog = true"
                        >
                            <Trash2 class="mr-2 h-4 w-4" />
                            {{ $t('Delete Key') }}
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>

            <!-- Main content -->
            <div class="grid gap-6 lg:grid-cols-3">
                <!-- Left column - Key details -->
                <div class="space-y-6 lg:col-span-2">
                    <!-- Key information card -->
                    <Card>
                        <CardHeader>
                            <CardTitle>{{ $t('Key Information') }}</CardTitle>
                            <CardDescription>
                                {{
                                    $t('Details and metadata for this key pair')
                                }}
                            </CardDescription>
                        </CardHeader>
                        <CardContent class="space-y-6">
                            <!-- Algorithm and size -->
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <Label
                                        class="text-sm text-muted-foreground"
                                        >{{ $t('Algorithm') }}</Label
                                    >
                                    <div class="mt-1 flex items-center gap-2">
                                        <Badge
                                            :class="
                                                getAlgorithmColor(
                                                    keyData.algorithm_used,
                                                )
                                            "
                                        >
                                            {{
                                                keyData.algorithm_used.toUpperCase()
                                            }}
                                        </Badge>
                                        <span class="text-sm"
                                            >{{ keyData.key_size }} bits</span
                                        >
                                    </div>
                                </div>
                                <div>
                                    <Label
                                        class="text-sm text-muted-foreground"
                                        >{{ $t('Key ID') }}</Label
                                    >
                                    <div class="mt-1 flex items-center gap-2">
                                        <span class="font-mono text-sm"
                                            >{{
                                                keyData.key_identifier.substring(
                                                    0,
                                                    8,
                                                )
                                            }}...</span
                                        >
                                        <TooltipProvider>
                                            <Tooltip>
                                                <TooltipTrigger as-child>
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        class="h-6 w-6"
                                                        @click="
                                                            copyToClipboard(
                                                                keyData.key_identifier,
                                                            )
                                                        "
                                                    >
                                                        <Copy class="h-3 w-3" />
                                                    </Button>
                                                </TooltipTrigger>
                                                <TooltipContent>
                                                    {{ $t('Copy Key ID') }}
                                                </TooltipContent>
                                            </Tooltip>
                                        </TooltipProvider>
                                    </div>
                                </div>
                            </div>

                            <Separator />

                            <!-- Validity period -->
                            <div>
                                <Label class="text-sm text-muted-foreground">{{
                                    $t('Validity Period')
                                }}</Label>
                                <div class="mt-2 grid grid-cols-2 gap-4">
                                    <div>
                                        <span
                                            class="text-xs text-muted-foreground"
                                            >{{ $t('Valid from') }}</span
                                        >
                                        <p class="text-sm">
                                            {{
                                                formatDateTime(
                                                    keyData.valid_from,
                                                ) || $t('Immediately')
                                            }}
                                        </p>
                                    </div>
                                    <div>
                                        <span
                                            class="text-xs text-muted-foreground"
                                            >{{ $t('Valid until') }}</span
                                        >
                                        <p class="text-sm">
                                            {{
                                                formatDateTime(
                                                    keyData.valid_to,
                                                ) || $t('Never expires')
                                            }}
                                        </p>
                                    </div>
                                </div>
                                <div class="mt-2">
                                    <Badge
                                        variant="outline"
                                        :class="validityStatus.color"
                                    >
                                        <Clock class="mr-1 h-3 w-3" />
                                        {{ validityStatus.label }}
                                    </Badge>
                                </div>
                            </div>

                            <Separator />

                            <!-- Certificate information -->
                            <div
                                v-if="
                                    keyData.certificate_data ||
                                    keyData.certificate_issuer
                                "
                            >
                                <Label class="text-sm text-muted-foreground">{{
                                    $t('Certificate Information')
                                }}</Label>
                                <div class="mt-2 space-y-2">
                                    <div v-if="keyData.certificate_issuer">
                                        <span
                                            class="text-xs text-muted-foreground"
                                            >{{ $t('Issuer') }}</span
                                        >
                                        <p class="text-sm">
                                            {{ keyData.certificate_issuer }}
                                        </p>
                                    </div>
                                    <div v-if="keyData.certificate_data">
                                        <span
                                            class="text-xs text-muted-foreground"
                                            >{{ $t('Certificate') }}</span
                                        >
                                        <p class="truncate font-mono text-xs">
                                            {{ keyData.certificate_data }}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <!-- Public Key -->
                    <Card>
                        <CardHeader
                            class="flex flex-row items-center justify-between"
                        >
                            <div>
                                <CardTitle>{{ $t('Public Key') }}</CardTitle>
                                <CardDescription>
                                    {{
                                        $t(
                                            'Share this key to allow others to verify your signatures',
                                        )
                                    }}
                                </CardDescription>
                            </div>
                            <div class="flex gap-2">
                                <TooltipProvider>
                                    <Tooltip>
                                        <TooltipTrigger as-child>
                                            <Button
                                                variant="outline"
                                                size="icon"
                                                @click="
                                                    copyToClipboard(
                                                        keyData.public_key,
                                                    )
                                                "
                                            >
                                                <Copy class="h-4 w-4" />
                                            </Button>
                                        </TooltipTrigger>
                                        <TooltipContent>
                                            {{ $t('Copy public key') }}
                                        </TooltipContent>
                                    </Tooltip>
                                </TooltipProvider>
                                <Button variant="outline" size="icon" as-child>
                                    <Link
                                        :href="
                                            keyRoutes.download.url(keyData.id)
                                        "
                                    >
                                        <Download class="h-4 w-4" />
                                    </Link>
                                </Button>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    @click="showPublicKey = !showPublicKey"
                                >
                                    <Eye
                                        v-if="!showPublicKey"
                                        class="mr-2 h-4 w-4"
                                    />
                                    <EyeOff v-else class="mr-2 h-4 w-4" />
                                    {{
                                        showPublicKey ? $t('Hide') : $t('Show')
                                    }}
                                </Button>
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div class="relative">
                                <pre
                                    v-if="showPublicKey"
                                    class="overflow-x-auto rounded-lg bg-muted p-4 font-mono text-xs"
                                    >{{ keyData.public_key }}</pre>
                                <div
                                    v-else
                                    class="rounded-lg bg-muted p-4 text-center text-muted-foreground"
                                >
                                    <Lock
                                        class="mx-auto mb-2 h-8 w-8 opacity-50"
                                    />
                                    <p class="text-sm">
                                        {{
                                            $t(
                                                'Public key is hidden. Click "Show" to view.',
                                            )
                                        }}
                                    </p>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <!-- Usage statistics -->
                    <Card>
                        <CardHeader>
                            <CardTitle>{{ $t('Usage Statistics') }}</CardTitle>
                            <CardDescription>
                                {{ $t('How this key has been used') }}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div class="grid grid-cols-3 gap-4">
                                <div
                                    class="rounded-lg bg-muted p-4 text-center"
                                >
                                    <FileText
                                        class="mx-auto mb-2 h-6 w-6 text-muted-foreground"
                                    />
                                    <span class="text-2xl font-bold">{{
                                        keyData.signatures_count
                                    }}</span>
                                    <p class="text-xs text-muted-foreground">
                                        {{ $t('Signatures') }}
                                    </p>
                                </div>
                                <div
                                    class="rounded-lg bg-muted p-4 text-center"
                                >
                                    <History
                                        class="mx-auto mb-2 h-6 w-6 text-muted-foreground"
                                    />
                                    <span class="text-sm font-medium">{{
                                        formatDateTime(keyData.last_used) ||
                                        $t('Never')
                                    }}</span>
                                    <p class="text-xs text-muted-foreground">
                                        {{ $t('Last used') }}
                                    </p>
                                </div>
                                <div
                                    class="rounded-lg bg-muted p-4 text-center"
                                >
                                    <Calendar
                                        class="mx-auto mb-2 h-6 w-6 text-muted-foreground"
                                    />
                                    <span class="text-sm font-medium">{{
                                        formatDateTime(keyData.created_at)
                                    }}</span>
                                    <p class="text-xs text-muted-foreground">
                                        {{ $t('Created') }}
                                    </p>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <!-- Right column - Status & Actions -->
                <div class="space-y-6">
                    <!-- Status card -->
                    <Card>
                        <CardHeader>
                            <CardTitle>{{ $t('Key Status') }}</CardTitle>
                        </CardHeader>
                        <CardContent class="space-y-4">
                            <div class="flex items-center justify-between">
                                <span class="text-sm">{{ $t('Status') }}</span>
                                <Badge :class="status.color" class="capitalize">
                                    <component
                                        :is="status.icon"
                                        class="mr-1 h-3 w-3"
                                    />
                                    {{ status.label }}
                                </Badge>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="text-sm">{{
                                    $t('Default key')
                                }}</span>
                                <Badge
                                    :variant="
                                        keyData.is_default
                                            ? 'default'
                                            : 'outline'
                                    "
                                >
                                    <Star
                                        v-if="keyData.is_default"
                                        class="mr-1 h-3 w-3 fill-current"
                                    />
                                    {{
                                        keyData.is_default
                                            ? $t('Yes')
                                            : $t('No')
                                    }}
                                </Badge>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="text-sm">{{
                                    $t('Signatures')
                                }}</span>
                                <span class="text-sm font-medium">{{
                                    keyData.signatures_count
                                }}</span>
                            </div>
                            <Separator />

                            <!-- Quick actions -->
                            <div class="space-y-2">
                                <Button
                                    v-if="keyData.is_revoked"
                                    class="w-full"
                                    variant="outline"
                                    disabled
                                >
                                    <Ban class="mr-2 h-4 w-4" />
                                    {{ $t('Key Revoked') }}
                                </Button>
                                <Button
                                    v-else-if="!keyData.is_active"
                                    class="w-full"
                                    @click="handleActivate"
                                >
                                    <CheckCircle2 class="mr-2 h-4 w-4" />
                                    {{ $t('Activate Key') }}
                                </Button>
                                <Button
                                    v-else-if="!keyData.is_default"
                                    class="w-full"
                                    @click="handleSetDefault"
                                >
                                    <Star class="mr-2 h-4 w-4" />
                                    {{ $t('Set as Default') }}
                                </Button>

                                <Button
                                    v-if="
                                        !keyData.is_revoked &&
                                        !keyData.is_default &&
                                        keyData.is_active
                                    "
                                    variant="destructive"
                                    class="w-full"
                                    @click="showRevokeDialog = true"
                                >
                                    <Ban class="mr-2 h-4 w-4" />
                                    {{ $t('Revoke Key') }}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>

                    <!-- Security warnings -->
                    <Card v-if="!keyData.is_revoked && keyData.is_active">
                        <CardHeader>
                            <CardTitle
                                class="flex items-center gap-2 text-yellow-600 dark:text-yellow-500"
                            >
                                <AlertTriangle class="h-5 w-5" />
                                {{ $t('Security') }}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <Alert>
                                <AlertTitle>{{
                                    $t('Private key security')
                                }}</AlertTitle>
                                <AlertDescription>
                                    {{
                                        $t(
                                            'Never share your private key. Keep an encrypted backup (.p12) in a safe place: it lets you restore this key if the server is lost.',
                                        )
                                    }}
                                </AlertDescription>
                            </Alert>
                            <Button
                                variant="outline"
                                class="mt-4 w-full"
                                @click="showPasswordDialog = true"
                            >
                                <Lock class="mr-2 h-4 w-4" />
                                {{ $t('Export encrypted backup (.p12)') }}
                            </Button>
                        </CardContent>
                    </Card>

                    <!-- Revocation info -->
                    <Card v-if="keyData.is_revoked">
                        <CardHeader>
                            <CardTitle
                                class="flex items-center gap-2 text-red-600 dark:text-red-500"
                            >
                                <Ban class="h-5 w-5" />
                                {{ $t('Revoked') }}
                            </CardTitle>
                        </CardHeader>
                        <CardContent class="space-y-2">
                            <div>
                                <span class="text-xs text-muted-foreground">{{
                                    $t('Revoked at')
                                }}</span>
                                <p class="text-sm">
                                    {{ formatDateTime(keyData.revoked_at) }}
                                </p>
                            </div>
                            <div v-if="keyData.revoked_reason">
                                <span class="text-xs text-muted-foreground">{{
                                    $t('Reason')
                                }}</span>
                                <p class="text-sm">
                                    {{ keyData.revoked_reason }}
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>

            <!-- Revoke Dialog -->
            <Dialog v-model:open="showRevokeDialog">
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle
                            class="flex items-center gap-2 text-red-600 dark:text-red-500"
                        >
                            <Ban class="h-5 w-5" />
                            {{ $t('Revoke Key') }}
                        </DialogTitle>
                        <DialogDescription>
                            {{
                                $t(
                                    'Are you sure you want to revoke this key? This action cannot be undone. Revoked keys cannot be used for new signatures.',
                                )
                            }}
                        </DialogDescription>
                    </DialogHeader>
                    <form @submit.prevent="handleRevoke">
                        <div class="space-y-4 py-4">
                            <div class="space-y-2">
                                <Label for="reason">{{
                                    $t('Reason (optional)')
                                }}</Label>
                                <Textarea
                                    id="reason"
                                    v-model="revokeForm.reason"
                                    :placeholder="
                                        $t('Why are you revoking this key?')
                                    "
                                    rows="{3}"
                                />
                            </div>
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                @click="showRevokeDialog = false"
                            >
                                {{ $t('Cancel') }}
                            </Button>
                            <Button
                                type="submit"
                                variant="destructive"
                                :disabled="revokeForm.processing"
                            >
                                <Ban class="mr-2 h-4 w-4" />
                                {{ $t('Revoke Key') }}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <!-- Delete Dialog -->
            <Dialog v-model:open="showDeleteDialog">
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle
                            class="flex items-center gap-2 text-red-600 dark:text-red-500"
                        >
                            <Trash2 class="h-5 w-5" />
                            {{ $t('Delete Key') }}
                        </DialogTitle>
                        <DialogDescription>
                            {{
                                $t(
                                    'Are you sure you want to delete this key? This action cannot be undone. Only a key that has never signed a document can be deleted.',
                                )
                            }}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="showDeleteDialog = false"
                        >
                            {{ $t('Cancel') }}
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            @click="handleDelete"
                        >
                            <Trash2 class="mr-2 h-4 w-4" />
                            {{ $t('Delete Key') }}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <!-- Encrypted backup dialog -->
            <Dialog v-model:open="showPasswordDialog">
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{{
                            $t('Export encrypted backup')
                        }}</DialogTitle>
                        <DialogDescription>
                            {{
                                $t(
                                    'The backup (.p12) contains your private key and its certificate, protected by a passphrase you choose. Without the passphrase it cannot be opened, and we cannot recover it for you.',
                                )
                            }}
                        </DialogDescription>
                    </DialogHeader>
                    <form @submit.prevent="handleExportBackup">
                        <div class="space-y-4 py-4">
                            <div class="space-y-2">
                                <Label for="backup-password">{{
                                    $t('Your account password')
                                }}</Label>
                                <Input
                                    id="backup-password"
                                    type="password"
                                    autocomplete="current-password"
                                    v-model="backupForm.password"
                                />
                                <InputError
                                    :message="backup.errors.value.password"
                                />
                            </div>
                            <div class="space-y-2">
                                <Label for="backup-passphrase">{{
                                    $t('Backup passphrase')
                                }}</Label>
                                <Input
                                    id="backup-passphrase"
                                    type="password"
                                    autocomplete="new-password"
                                    minlength="12"
                                    v-model="backupForm.passphrase"
                                    :placeholder="$t('At least 12 characters')"
                                />
                                <InputError
                                    :message="backup.errors.value.passphrase"
                                />
                            </div>
                            <div class="space-y-2">
                                <Label for="backup-passphrase-confirmation">{{
                                    $t('Confirm passphrase')
                                }}</Label>
                                <Input
                                    id="backup-passphrase-confirmation"
                                    type="password"
                                    autocomplete="new-password"
                                    v-model="backupForm.passphrase_confirmation"
                                />
                            </div>
                            <p
                                v-if="backup.message.value"
                                class="text-sm text-destructive"
                            >
                                {{ backup.message.value }}
                            </p>
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                @click="showPasswordDialog = false"
                            >
                                {{ $t('Cancel') }}
                            </Button>
                            <Button
                                type="submit"
                                :disabled="backup.processing.value"
                            >
                                <Lock class="mr-2 h-4 w-4" />
                                {{ $t('Download backup') }}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    </AppLayout>
</template>

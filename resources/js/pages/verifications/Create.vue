<!-- resources/js/pages/verifications/Create.vue -->
<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    ShieldCheck,
    Upload,
    FileText,
    CheckCircle2,
    XCircle,
    Loader2,
    X,
    User,
    Globe,
    FileSignature,
    Copy,
    History,
    Calendar,
    Fingerprint,
} from 'lucide-vue-next';
import { ref, computed, watch } from 'vue';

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
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Progress } from '@/components/ui/progress';
import { Separator } from '@/components/ui/separator';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime, signatureStatusLabel, t } from '@/lib/i18n';
import { absoluteUrl } from '@/lib/utils';
import { dashboard } from '@/routes';
import verificationRoutes from '@/routes/verifications';
import { type BreadcrumbItem } from '@/types';

interface Signature {
    id: number;
    file_name: string;
    signer_name: string;
    signed_at: string;
}

/** Recontrôle d'une signature enregistrée (`?signature_id=`), calculé par le serveur. */
interface SignatureCheck {
    success: boolean;
    message: string;
    details: {
        signature_valid: boolean;
        signature_status?: string;
        document_integrity: boolean;
        /** Faux : document plus conservé, intégrité non mesurée (≠ modifié). */
        document_checked?: boolean;
        signer: string;
        signed_at: string;
        algorithm: string;
        fingerprint: string;
        file_name?: string;
        warning?: string;
    };
}

const props = defineProps<{
    recentSignatures?: Signature[];
    signatureCheck?: SignatureCheck | null;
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
        title: t('Verify File'),
        href: verificationRoutes.create.url(),
    },
]);

const form = useForm({
    file: null as File | null,
    signature_file: null as File | null,
    include_details: true,
});

const selectedFile = ref<File | null>(null);
const selectedSignatureFile = ref<File | null>(null);
const isDragging = ref(false);
const isDraggingSignature = ref(false);
const showResultDialog = ref(false);
const verificationResult = ref<null | {
    success: boolean;
    message: string;
    details: {
        signature_valid: boolean;
        signature_status?: string;
        document_integrity: boolean;
        /** Faux : document plus conservé, intégrité non mesurée (≠ modifié). */
        document_checked?: boolean;
        signer: string;
        signed_at: string;
        algorithm: string;
        fingerprint: string;
        certificate_info?: any;
        signatures_found?: number;
        file_name?: string;
        warning?: string;
    };
    verification_id?: number;
    token?: string;
}>(null);

// Arrivée par le bouton « Vérifier » d'une signature : le résultat s'affiche directement.
watch(
    () => props.signatureCheck,
    (check) => {
        if (check) {
            verificationResult.value = { ...check };
            showResultDialog.value = true;
        }
    },
    { immediate: true },
);

const isVerifying = ref(false);
const verificationProgress = ref(0);

const handleFileSelect = (event: Event) => {
    const input = event.target as HTMLInputElement;
    if (input.files && input.files[0]) {
        const file = input.files[0];
        selectedFile.value = file;
        form.file = file as any;
    }
};

const handleSignatureSelect = (event: Event) => {
    const input = event.target as HTMLInputElement;
    if (input.files && input.files[0]) {
        const file = input.files[0];
        selectedSignatureFile.value = file;
        form.signature_file = file as any;
    }
};

const handleDrop = (event: DragEvent, type: 'file' | 'signature') => {
    event.preventDefault();
    if (type === 'file') {
        isDragging.value = false;
    } else {
        isDraggingSignature.value = false;
    }

    if (event.dataTransfer?.files && event.dataTransfer.files[0]) {
        const file = event.dataTransfer.files[0];
        if (type === 'file') {
            selectedFile.value = file;
            form.file = file as any;
        } else {
            selectedSignatureFile.value = file;
            form.signature_file = file as any;
        }
    }
};

const removeFile = (type: 'file' | 'signature') => {
    if (type === 'file') {
        selectedFile.value = null;
        form.file = null;
    } else {
        selectedSignatureFile.value = null;
        form.signature_file = null;
    }
};

const submit = () => {
    isVerifying.value = true;
    verificationProgress.value = 0;

    // Simuler la progression
    const interval = setInterval(() => {
        verificationProgress.value += 10;
        if (verificationProgress.value >= 100) {
            clearInterval(interval);
        }
    }, 300);

    form.post(verificationRoutes.store.url(), {
        onSuccess: (page) => {
            clearInterval(interval);
            verificationProgress.value = 100;

            const result = page.props.verificationResult as any;
            if (result) {
                verificationResult.value = {
                    success: result.success,
                    message: result.message,
                    details: result.details,
                    verification_id: result.id,
                    token: result.token,
                };
                showResultDialog.value = true;
            }

            isVerifying.value = false;
        },
        onError: () => {
            clearInterval(interval);
            isVerifying.value = false;
            verificationResult.value = {
                success: false,
                message: t('Verification failed. Please try again.'),
                details: {} as any,
            };
            showResultDialog.value = true;
        },
    });
};

const resetForm = () => {
    selectedFile.value = null;
    selectedSignatureFile.value = null;
    form.reset();
    verificationResult.value = null;
    showResultDialog.value = false;
};

const formatFileSize = (bytes: number) => {
    if (bytes === 0) return '0 ' + t('Bytes');
    const k = 1024;
    const sizes = [t('Bytes'), t('KB'), t('MB'), t('GB')];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
};

const copyToClipboard = (text: string) => {
    navigator.clipboard.writeText(text);
};

const getFileIcon = (filename: string) => {
    const ext = filename.split('.').pop()?.toLowerCase();
    if (ext === 'pdf') return FileText;
    if (['p7s', 'p7m'].includes(ext || '')) return FileSignature;
    return FileText;
};

const formatDate = (date: string) => {
    return formatDateTime(date);
};
</script>

<template>
    <Head :title="$t('Verify File')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-6 p-6">
            <!-- Header -->
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight">
                        {{ $t('Verify File') }}
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        {{
                            $t(
                                'Verify the authenticity and integrity of a signed document',
                            )
                        }}
                    </p>
                </div>
                <div class="flex gap-2">
                    <Button variant="outline" as-child>
                        <Link :href="verificationRoutes.index.url()">
                            <History class="mr-2 h-4 w-4" />
                            {{ $t('History') }}
                        </Link>
                    </Button>
                </div>
            </div>

            <!-- Main Content -->
            <div class="grid gap-6 lg:grid-cols-3">
                <!-- Left Column - Upload Form -->
                <div class="space-y-6 lg:col-span-2">
                    <!-- Upload Form -->
                    <Card>
                        <CardHeader>
                            <CardTitle>{{
                                $t('Upload Files for Verification')
                            }}</CardTitle>
                            <CardDescription>
                                {{
                                    $t(
                                        'Upload the signed document and its signature file',
                                    )
                                }}
                            </CardDescription>
                        </CardHeader>
                        <CardContent class="space-y-6">
                            <!-- Document Upload -->
                            <div class="space-y-2">
                                <Label>{{ $t('Document') }}</Label>
                                <div
                                    v-if="!selectedFile"
                                    class="rounded-lg border-2 border-dashed p-6 transition-colors"
                                    :class="{
                                        'border-primary bg-primary/5':
                                            isDragging,
                                        'border-border hover:border-muted-foreground/50':
                                            !isDragging,
                                    }"
                                    @dragenter.prevent="isDragging = true"
                                    @dragover.prevent="isDragging = true"
                                    @dragleave.prevent="isDragging = false"
                                    @drop.prevent="(e) => handleDrop(e, 'file')"
                                >
                                    <div
                                        class="flex flex-col items-center justify-center text-center"
                                    >
                                        <div
                                            class="mb-2 rounded-full bg-primary/10 p-2"
                                        >
                                            <Upload
                                                class="h-5 w-5 text-primary"
                                            />
                                        </div>
                                        <p class="text-sm font-medium">
                                            {{ $t('Drop your document here') }}
                                        </p>
                                        <p
                                            class="mb-2 text-xs text-muted-foreground"
                                        >
                                            {{ $t('or') }}
                                        </p>
                                        <Input
                                            type="file"
                                            class="hidden"
                                            id="file-upload"
                                            @change="handleFileSelect"
                                        />
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            as-child
                                        >
                                            <label
                                                for="file-upload"
                                                class="cursor-pointer"
                                            >
                                                {{ $t('Browse Files') }}
                                            </label>
                                        </Button>
                                    </div>
                                </div>

                                <!-- File Preview -->
                                <div
                                    v-else
                                    class="flex items-start justify-between rounded-lg bg-muted/50 p-3"
                                >
                                    <div class="flex items-start gap-2">
                                        <div
                                            class="rounded bg-primary/10 p-1.5"
                                        >
                                            <component
                                                :is="
                                                    getFileIcon(
                                                        selectedFile.name,
                                                    )
                                                "
                                                class="h-4 w-4 text-primary"
                                            />
                                        </div>
                                        <div>
                                            <p class="text-sm font-medium">
                                                {{ selectedFile.name }}
                                            </p>
                                            <p
                                                class="text-xs text-muted-foreground"
                                            >
                                                {{
                                                    formatFileSize(
                                                        selectedFile.size,
                                                    )
                                                }}
                                            </p>
                                        </div>
                                    </div>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="h-6 w-6"
                                        @click="removeFile('file')"
                                    >
                                        <X class="h-3 w-3" />
                                    </Button>
                                </div>
                            </div>

                            <!-- Signature File Upload -->
                            <div class="space-y-2">
                                <Label>{{
                                    $t('Signature File (optional)')
                                }}</Label>
                                <div
                                    v-if="!selectedSignatureFile"
                                    class="rounded-lg border-2 border-dashed p-6 transition-colors"
                                    :class="{
                                        'border-primary bg-primary/5':
                                            isDraggingSignature,
                                        'border-border hover:border-muted-foreground/50':
                                            !isDraggingSignature,
                                    }"
                                    @dragenter.prevent="
                                        isDraggingSignature = true
                                    "
                                    @dragover.prevent="
                                        isDraggingSignature = true
                                    "
                                    @dragleave.prevent="
                                        isDraggingSignature = false
                                    "
                                    @drop.prevent="
                                        (e) => handleDrop(e, 'signature')
                                    "
                                >
                                    <div
                                        class="flex flex-col items-center justify-center text-center"
                                    >
                                        <div
                                            class="mb-2 rounded-full bg-primary/10 p-2"
                                        >
                                            <FileSignature
                                                class="h-5 w-5 text-primary"
                                            />
                                        </div>
                                        <p class="text-sm font-medium">
                                            {{ $t('Drop signature file here') }}
                                        </p>
                                        <p
                                            class="mb-2 text-xs text-muted-foreground"
                                        >
                                            {{ $t('or') }}
                                        </p>
                                        <Input
                                            type="file"
                                            class="hidden"
                                            id="signature-upload"
                                            @change="handleSignatureSelect"
                                            accept=".p7s,.p7m,.sig,.signature"
                                        />
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            as-child
                                        >
                                            <label
                                                for="signature-upload"
                                                class="cursor-pointer"
                                            >
                                                {{ $t('Browse Files') }}
                                            </label>
                                        </Button>
                                    </div>
                                </div>

                                <!-- Signature File Preview -->
                                <div
                                    v-else
                                    class="flex items-start justify-between rounded-lg bg-muted/50 p-3"
                                >
                                    <div class="flex items-start gap-2">
                                        <div
                                            class="rounded bg-primary/10 p-1.5"
                                        >
                                            <FileSignature
                                                class="h-4 w-4 text-primary"
                                            />
                                        </div>
                                        <div>
                                            <p class="text-sm font-medium">
                                                {{ selectedSignatureFile.name }}
                                            </p>
                                            <p
                                                class="text-xs text-muted-foreground"
                                            >
                                                {{
                                                    formatFileSize(
                                                        selectedSignatureFile.size,
                                                    )
                                                }}
                                            </p>
                                        </div>
                                    </div>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="h-6 w-6"
                                        @click="removeFile('signature')"
                                    >
                                        <X class="h-3 w-3" />
                                    </Button>
                                </div>
                            </div>

                            <!-- Options -->
                            <div class="space-y-3">
                                <div class="flex items-center space-x-2">
                                    <Checkbox
                                        id="include_details"
                                        v-model="form.include_details"
                                    />
                                    <Label
                                        for="include_details"
                                        class="text-sm font-normal"
                                    >
                                        {{
                                            $t(
                                                'Include detailed verification report',
                                            )
                                        }}
                                    </Label>
                                </div>
                            </div>

                            <!-- Progress Bar -->
                            <div v-if="isVerifying" class="space-y-2">
                                <div class="flex justify-between text-sm">
                                    <span>{{ $t('Verifying...') }}</span>
                                    <span>{{ verificationProgress }}%</span>
                                </div>
                                <Progress
                                    :model-value="verificationProgress"
                                    class="h-2"
                                />
                            </div>
                        </CardContent>
                        <CardFooter>
                            <Button
                                type="submit"
                                class="w-full"
                                :disabled="isVerifying || !selectedFile"
                                @click="submit"
                            >
                                <Loader2
                                    v-if="isVerifying"
                                    class="mr-2 h-4 w-4 animate-spin"
                                />
                                <ShieldCheck v-else class="mr-2 h-4 w-4" />
                                {{
                                    isVerifying
                                        ? $t('Verifying...')
                                        : $t('Verify Signature')
                                }}
                            </Button>
                        </CardFooter>
                    </Card>
                </div>

                <!-- Right Column - Info & Recent Signatures -->
                <div class="space-y-6">
                    <!-- Info Card -->
                    <Card>
                        <CardHeader>
                            <CardTitle class="text-sm font-medium">{{
                                $t('About Verification')
                            }}</CardTitle>
                        </CardHeader>
                        <CardContent class="space-y-3 text-sm">
                            <div class="flex items-start gap-2">
                                <CheckCircle2
                                    class="mt-0.5 h-4 w-4 shrink-0 text-green-600"
                                />
                                <p>
                                    {{
                                        $t(
                                            'Verifies the cryptographic signature authenticity',
                                        )
                                    }}
                                </p>
                            </div>
                            <div class="flex items-start gap-2">
                                <CheckCircle2
                                    class="mt-0.5 h-4 w-4 shrink-0 text-green-600"
                                />
                                <p>
                                    {{
                                        $t(
                                            'Checks if the document has been modified since signing',
                                        )
                                    }}
                                </p>
                            </div>
                            <div class="flex items-start gap-2">
                                <CheckCircle2
                                    class="mt-0.5 h-4 w-4 shrink-0 text-green-600"
                                />
                                <p>
                                    {{
                                        $t(
                                            'Identifies the signer and signing time',
                                        )
                                    }}
                                </p>
                            </div>
                        </CardContent>
                    </Card>

                    <!-- Recent Signatures -->
                    <Card
                        v-if="recentSignatures && recentSignatures.length > 0"
                    >
                        <CardHeader>
                            <CardTitle class="text-sm font-medium">{{
                                $t('Recent Signatures')
                            }}</CardTitle>
                        </CardHeader>
                        <CardContent class="space-y-3">
                            <div
                                v-for="sig in recentSignatures"
                                :key="sig.id"
                                class="flex cursor-pointer items-center justify-between rounded-lg p-2 hover:bg-muted/50"
                                @click="
                                    $inertia.visit(
                                        verificationRoutes.create.url({
                                            query: {
                                                signature_id: sig.id,
                                            },
                                        }),
                                    )
                                "
                            >
                                <div class="flex items-center gap-2">
                                    <FileText
                                        class="h-4 w-4 text-muted-foreground"
                                    />
                                    <div>
                                        <p class="text-sm font-medium">
                                            {{ sig.file_name }}
                                        </p>
                                        <p
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ sig.signer_name }} •
                                            {{ sig.signed_at }}
                                        </p>
                                    </div>
                                </div>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    class="h-6 w-6"
                                >
                                    <ShieldCheck class="h-3 w-3" />
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>

            <!-- Result Dialog -->
            <Dialog
                :open="showResultDialog"
                @update:open="showResultDialog = false"
            >
                <DialogContent class="sm:max-w-[600px]">
                    <DialogHeader>
                        <div class="flex items-center gap-3">
                            <div
                                :class="
                                    verificationResult?.success
                                        ? 'text-green-600'
                                        : 'text-red-600'
                                "
                            >
                                <component
                                    :is="
                                        verificationResult?.success
                                            ? CheckCircle2
                                            : XCircle
                                    "
                                    class="h-8 w-8"
                                />
                            </div>
                            <div>
                                <DialogTitle>
                                    {{
                                        verificationResult?.success
                                            ? $t('Verification Successful')
                                            : $t('Verification Failed')
                                    }}
                                </DialogTitle>
                                <DialogDescription>
                                    {{ verificationResult?.message }}
                                </DialogDescription>
                            </div>
                        </div>
                    </DialogHeader>

                    <div
                        v-if="verificationResult?.details"
                        class="space-y-4 py-4"
                    >
                        <div class="grid grid-cols-2 gap-4">
                            <div class="space-y-2">
                                <div class="text-sm text-muted-foreground">
                                    {{ $t('Signature Status') }}
                                </div>
                                <Badge
                                    :class="
                                        verificationResult.details
                                            .signature_valid
                                            ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300'
                                            : 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-300'
                                    "
                                >
                                    {{
                                        signatureStatusLabel(
                                            verificationResult.details
                                                .signature_valid,
                                            verificationResult.details
                                                .signature_status,
                                        )
                                    }}
                                </Badge>
                            </div>
                            <div class="space-y-2">
                                <div class="text-sm text-muted-foreground">
                                    {{ $t('Document Integrity') }}
                                </div>
                                <Badge
                                    v-if="
                                        verificationResult.details
                                            .document_checked === false
                                    "
                                    class="bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300"
                                >
                                    {{ $t('Not checkable') }}
                                </Badge>
                                <Badge
                                    v-else
                                    :class="
                                        verificationResult.details
                                            .document_integrity
                                            ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300'
                                            : 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-300'
                                    "
                                >
                                    {{
                                        verificationResult.details
                                            .document_integrity
                                            ? $t('Intact')
                                            : $t('Modified')
                                    }}
                                </Badge>
                            </div>
                        </div>

                        <Separator />

                        <div class="space-y-3">
                            <div class="flex items-center gap-2">
                                <User class="h-4 w-4 text-muted-foreground" />
                                <span class="text-sm"
                                    ><span class="text-muted-foreground">{{
                                        $t('Signer:')
                                    }}</span>
                                    {{
                                        verificationResult.details.signer
                                    }}</span
                                >
                            </div>
                            <div class="flex items-center gap-2">
                                <Calendar
                                    class="h-4 w-4 text-muted-foreground"
                                />
                                <span class="text-sm"
                                    ><span class="text-muted-foreground">{{
                                        $t('Signed at:')
                                    }}</span>
                                    {{
                                        formatDate(
                                            verificationResult.details
                                                .signed_at,
                                        )
                                    }}</span
                                >
                            </div>
                            <div class="flex items-center gap-2">
                                <ShieldCheck
                                    class="h-4 w-4 text-muted-foreground"
                                />
                                <span class="text-sm"
                                    ><span class="text-muted-foreground">{{
                                        $t('Algorithm:')
                                    }}</span>
                                    {{
                                        verificationResult.details.algorithm
                                    }}</span
                                >
                            </div>
                            <div class="flex items-center gap-2">
                                <Fingerprint
                                    class="h-4 w-4 text-muted-foreground"
                                />
                                <span class="text-sm"
                                    ><span class="text-muted-foreground">{{
                                        $t('Fingerprint:')
                                    }}</span></span
                                >
                                <code
                                    class="ml-2 rounded bg-muted px-2 py-1 font-mono text-xs"
                                >
                                    {{ verificationResult.details.fingerprint }}
                                </code>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    class="h-6 w-6"
                                    @click="
                                        copyToClipboard(
                                            verificationResult.details
                                                .fingerprint,
                                        )
                                    "
                                >
                                    <Copy class="h-3 w-3" />
                                </Button>
                            </div>
                        </div>

                        <p
                            v-if="verificationResult.details.file_name"
                            class="mt-4 text-sm text-muted-foreground"
                        >
                            {{ $t('Document') }}:
                            <span class="font-medium text-foreground">{{
                                verificationResult.details.file_name
                            }}</span>
                        </p>

                        <p
                            v-if="verificationResult.details.warning"
                            class="mt-4 rounded-lg bg-yellow-100 p-3 text-sm text-yellow-800 dark:bg-yellow-900 dark:text-yellow-300"
                        >
                            {{ verificationResult.details.warning }}
                        </p>

                        <p
                            v-if="
                                (verificationResult.details.signatures_found ??
                                    0) > 1
                            "
                            class="mt-4 rounded-lg bg-muted p-3 text-sm text-muted-foreground"
                        >
                            {{
                                $t(
                                    'This document has been signed :count times. The most recent valid signature is shown: attach a signature file (.p7s) to verify that specific signature.',
                                    {
                                        count:
                                            verificationResult.details
                                                .signatures_found ?? 0,
                                    },
                                )
                            }}
                        </p>

                        <!-- Public Verification Link -->
                        <div
                            v-if="verificationResult.token"
                            class="mt-4 rounded-lg bg-muted p-3"
                        >
                            <div class="mb-2 flex items-center gap-2">
                                <Globe class="h-4 w-4 text-muted-foreground" />
                                <span class="text-sm font-medium">{{
                                    $t('Public Verification Link')
                                }}</span>
                            </div>
                            <div class="flex items-center gap-2">
                                <code
                                    class="flex-1 overflow-auto rounded bg-background p-2 text-xs"
                                >
                                    {{
                                        absoluteUrl(
                                            verificationRoutes.public.url({
                                                query: {
                                                    token: verificationResult.token,
                                                },
                                            }),
                                        )
                                    }}
                                </code>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    @click="
                                        copyToClipboard(
                                            absoluteUrl(
                                                verificationRoutes.public.url({
                                                    query: {
                                                        token: verificationResult.token,
                                                    },
                                                }),
                                            ),
                                        )
                                    "
                                >
                                    <Copy class="h-3 w-3" />
                                </Button>
                            </div>
                        </div>
                    </div>

                    <DialogFooter class="flex gap-2 sm:justify-between">
                        <Button
                            variant="outline"
                            @click="showResultDialog = false"
                        >
                            {{ $t('Close') }}
                        </Button>
                        <div class="flex gap-2">
                            <Button variant="outline" @click="resetForm">
                                {{ $t('Verify Another File') }}
                            </Button>
                            <Button
                                v-if="verificationResult?.verification_id"
                                as-child
                            >
                                <Link
                                    :href="
                                        verificationRoutes.show.url(
                                            verificationResult.verification_id,
                                        )
                                    "
                                >
                                    {{ $t('View Full Report') }}
                                </Link>
                            </Button>
                        </div>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    </AppLayout>
</template>

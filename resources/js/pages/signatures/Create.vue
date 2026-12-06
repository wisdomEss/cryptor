<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    FileSignature,
    Upload,
    Shield,
    KeyRound,
    MapPin,
    FileText,
    CheckCircle2,
    X,
    Info,
    Loader2,
    HelpCircle,
    File,
    Image,
    Archive,
    Code,
    Database,
    FileSpreadsheet,
} from 'lucide-vue-next';
import { ref, computed, watch } from 'vue';

import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
    HoverCard,
    HoverCardContent,
    HoverCardTrigger,
} from '@/components/ui/hover-card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import AppLayout from '@/layouts/AppLayout.vue';
import { t } from '@/lib/i18n';
import { dashboard } from '@/routes';
import keyRoutes from '@/routes/keys';
import signatureRoutes from '@/routes/signatures';
import { type BreadcrumbItem } from '@/types';

interface KeyPair {
    id: number;
    key_name: string;
    algorithm_used: string;
    key_size: number;
    is_default: boolean;
    fingerprint: string;
}

const props = defineProps<{
    keys: KeyPair[];
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    {
        title: t('Dashboard'),
        href: dashboard.url(),
    },
    {
        title: t('Signatures'),
        href: signatureRoutes.index.url(),
    },
    {
        title: t('Sign Document'),
        href: signatureRoutes.create.url(),
    },
]);

const form = useForm({
    file: null as File | null,
    key_pair_id: props.keys.find((k) => k.is_default)?.id || '',
    signing_reason: '',
    signing_location: '',
    contact_info: '',
    signature_format: '',
    include_visual: false,
    expires_in_days: 365,
});

const selectedFile = ref<File | null>(null);
const isDragging = ref(false);
const uploadProgress = ref(0);
const isUploading = ref(false);
const showFormatGuide = ref(false);
const recommendedFormat = ref<string | null>(null);

// Types de fichiers et formats recommandés
const fileTypeCategories = computed(() => ({
    document: {
        extensions: ['pdf', 'doc', 'docx', 'odt', 'rtf', 'txt'],
        icon: FileText,
        description: t('Text documents, contracts, reports'),
        recommended: 'cms',
        formats: ['cms', 'pdf'],
    },
    image: {
        extensions: ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'tiff', 'webp'],
        icon: Image,
        description: t('Images and photographs'),
        recommended: 'cms',
        formats: ['cms'],
    },
    archive: {
        extensions: ['zip', 'tar', 'gz', '7z', 'rar'],
        icon: Archive,
        description: t('Compressed files'),
        recommended: 'cms',
        formats: ['cms'],
    },
    code: {
        extensions: [
            'xml',
            'json',
            'yml',
            'yaml',
            'js',
            'ts',
            'php',
            'py',
            'java',
            'cpp',
            'c',
            'h',
        ],
        icon: Code,
        description: t('Source code, configuration files'),
        recommended: 'cms',
        formats: ['cms'],
    },
    executable: {
        extensions: ['exe', 'msi', 'deb', 'rpm', 'apk', 'appimage'],
        icon: File,
        description: t('Executables, installers'),
        recommended: 'cms',
        formats: ['cms'],
    },
    database: {
        extensions: ['sql', 'db', 'sqlite', 'mdb'],
        icon: Database,
        description: t('Databases, SQL scripts'),
        recommended: 'cms',
        formats: ['cms'],
    },
    spreadsheet: {
        extensions: ['xls', 'xlsx', 'ods', 'csv'],
        icon: FileSpreadsheet,
        description: t('Spreadsheets, structured data'),
        recommended: 'cms',
        formats: ['cms'],
    },
}));

// Options de format. Les deux produisent le même CMS détaché (.p7s) : le PDF n'est pas modifié.
const formatOptions = computed(() => [
    {
        value: 'cms',
        label: 'CMS',
        description: t('Detached signature (.p7s)'),
        longDescription: t(
            'Standard detached signature (CMS, RFC 5652). The document is not modified: the signature is a separate .p7s file.',
        ),
        useCases: t('Any file: contracts, archives, software, data'),
        icon: Shield,
        compatibility: t(
            'Broad: verifiable with OpenSSL and most signature tools',
        ),
    },
    {
        value: 'pdf',
        label: 'PDF',
        description: t('Detached signature of a PDF file'),
        longDescription: t(
            'The same CMS signature, recorded for a PDF document. The PDF itself is not modified: no signature is embedded in it.',
        ),
        useCases: t('PDF documents: invoices, forms, reports'),
        icon: FileText,
        compatibility: t('Same as CMS: verifiable with OpenSSL'),
    },
]);

const expirationOptions = computed(() => [
    { value: 30, label: t('30 days') },
    { value: 90, label: t('90 days') },
    { value: 180, label: t('6 months') },
    { value: 365, label: t('1 year') },
    { value: 730, label: t('2 years') },
    { value: 0, label: t('Never expires') },
]);

// Détection du type de fichier
const getFileCategory = (filename: string) => {
    const extension = filename.split('.').pop()?.toLowerCase() || '';

    for (const [category, info] of Object.entries(fileTypeCategories.value)) {
        if (info.extensions.includes(extension)) {
            return { category, ...info };
        }
    }

    // Type par défaut
    return {
        category: 'other',
        icon: File,
        description: t('Generic file'),
        recommended: 'cms',
        formats: ['cms'],
    };
};

// Met à jour le format recommandé quand un fichier est sélectionné
watch(selectedFile, (newFile) => {
    if (newFile) {
        const category = getFileCategory(newFile.name);
        recommendedFormat.value = category.recommended;

        // Pré-sélectionner le format recommandé si aucun n'est choisi
        if (!form.signature_format) {
            form.signature_format = category.recommended;
        }
    } else {
        recommendedFormat.value = null;
    }
});

const handleFileSelect = (event: Event) => {
    const input = event.target as HTMLInputElement;
    if (input.files && input.files[0]) {
        const file = input.files[0];
        selectedFile.value = file;
        form.file = file as any;
    }
};

const handleDrop = (event: DragEvent) => {
    event.preventDefault();
    isDragging.value = false;

    if (event.dataTransfer?.files && event.dataTransfer.files[0]) {
        const file = event.dataTransfer.files[0];
        selectedFile.value = file;
        form.file = file as any;
    }
};

const removeFile = () => {
    selectedFile.value = null;
    form.file = null;
    uploadProgress.value = 0;
    form.signature_format = '';
};

const submit = () => {
    form.post(signatureRoutes.store.url(), {
        onSuccess: () => {
            form.reset();
            selectedFile.value = null;
        },
    });
};

const formatFileSize = (bytes: number) => {
    if (bytes === 0) return '0 ' + t('Bytes');
    const k = 1024;
    const sizes = [t('Bytes'), t('KB'), t('MB'), t('GB')];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
};

const getAlgorithmColor = (algorithm: string) => {
    const colors: Record<string, string> = {
        rsa: 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-300',
        ecdsa: 'bg-purple-100 text-purple-800 dark:bg-purple-900 dark:text-purple-300',
        ed25519:
            'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300',
    };
    return (
        colors[algorithm.toLowerCase()] ||
        'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300'
    );
};

const fileCategoryIcon = computed(() => {
    if (!selectedFile.value) return File;
    const category = getFileCategory(selectedFile.value.name);
    return category.icon;
});
</script>

<template>
    <Head :title="$t('Sign Document')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-6 p-6">
            <!-- Header -->
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight">
                        {{ $t('Sign Document') }}
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        {{ $t('Apply your digital signature to a document') }}
                    </p>
                </div>
                <Button variant="outline" as-child>
                    <Link :href="signatureRoutes.index.url()">
                        <X class="mr-2 h-4 w-4" />
                        {{ $t('Cancel') }}
                    </Link>
                </Button>
            </div>

            <!-- Main Content -->
            <form @submit.prevent="submit" class="space-y-6">
                <!-- Two Column Layout -->
                <div class="grid gap-6 lg:grid-cols-3">
                    <!-- Left Column - File Upload & Signing Details -->
                    <div class="space-y-6 lg:col-span-2">
                        <!-- File Upload Card -->
                        <Card>
                            <CardHeader>
                                <CardTitle class="flex items-center gap-2">
                                    <FileText class="h-5 w-5" />
                                    {{ $t('Document to Sign') }}
                                </CardTitle>
                                <CardDescription>
                                    {{
                                        $t(
                                            'Upload the file you want to digitally sign',
                                        )
                                    }}
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <div
                                    v-if="!selectedFile"
                                    class="rounded-lg border-2 border-dashed p-8 transition-colors"
                                    :class="{
                                        'border-primary bg-primary/5':
                                            isDragging,
                                        'border-border hover:border-muted-foreground/50':
                                            !isDragging,
                                    }"
                                    @dragenter.prevent="isDragging = true"
                                    @dragover.prevent="isDragging = true"
                                    @dragleave.prevent="isDragging = false"
                                    @drop.prevent="handleDrop"
                                >
                                    <div
                                        class="flex flex-col items-center justify-center text-center"
                                    >
                                        <div
                                            class="mb-4 rounded-full bg-primary/10 p-3"
                                        >
                                            <Upload
                                                class="h-6 w-6 text-primary"
                                            />
                                        </div>
                                        <h3 class="mb-1 text-lg font-semibold">
                                            {{ $t('Drop your file here') }}
                                        </h3>
                                        <p
                                            class="mb-4 text-sm text-muted-foreground"
                                        >
                                            {{
                                                $t(
                                                    'or click to browse from your computer',
                                                )
                                            }}
                                        </p>
                                        <Input
                                            type="file"
                                            class="hidden"
                                            id="file-upload"
                                            @change="handleFileSelect"
                                            accept=".pdf,.doc,.docx,.txt,.xml,.json,.p7m,.zip,.tar,.gz,.exe,.deb,.sql,.jpg,.png,.xls,.xlsx"
                                        />
                                        <Button variant="outline" as-child>
                                            <label
                                                for="file-upload"
                                                class="cursor-pointer"
                                            >
                                                {{ $t('Choose File') }}
                                            </label>
                                        </Button>
                                        <p
                                            class="mt-4 text-xs text-muted-foreground"
                                        >
                                            {{
                                                $t(
                                                    'Supported: PDF, DOC, DOCX, TXT, XML, JSON, ZIP, EXE, DEB, SQL, Images, and more',
                                                )
                                            }}
                                        </p>
                                    </div>
                                </div>

                                <!-- File Preview -->
                                <div v-else class="space-y-4">
                                    <div
                                        class="flex items-start justify-between rounded-lg bg-muted/50 p-4"
                                    >
                                        <div class="flex items-start gap-3">
                                            <div
                                                class="rounded bg-primary/10 p-2"
                                            >
                                                <component
                                                    :is="fileCategoryIcon"
                                                    class="h-5 w-5 text-primary"
                                                />
                                            </div>
                                            <div>
                                                <h4 class="font-medium">
                                                    {{ selectedFile.name }}
                                                </h4>
                                                <div
                                                    class="mt-1 flex items-center gap-2"
                                                >
                                                    <span
                                                        class="text-xs text-muted-foreground"
                                                    >
                                                        {{
                                                            formatFileSize(
                                                                selectedFile.size,
                                                            )
                                                        }}
                                                    </span>
                                                    <span
                                                        class="text-xs text-muted-foreground"
                                                        >•</span
                                                    >
                                                    <span
                                                        class="text-xs text-muted-foreground"
                                                    >
                                                        {{
                                                            selectedFile.type ||
                                                            getFileCategory(
                                                                selectedFile.name,
                                                            ).description
                                                        }}
                                                    </span>
                                                </div>
                                                <!-- Recommendation badge -->
                                                <Badge
                                                    v-if="recommendedFormat"
                                                    variant="outline"
                                                    class="mt-2 text-xs"
                                                >
                                                    <CheckCircle2
                                                        class="mr-1 h-3 w-3 text-green-600"
                                                    />
                                                    {{
                                                        $t(
                                                            'Recommended: :format',
                                                            {
                                                                format:
                                                                    formatOptions.find(
                                                                        (f) =>
                                                                            f.value ===
                                                                            recommendedFormat,
                                                                    )?.label ??
                                                                    '',
                                                            },
                                                        )
                                                    }}
                                                </Badge>
                                            </div>
                                        </div>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            @click="removeFile"
                                        >
                                            <X class="h-4 w-4" />
                                        </Button>
                                    </div>

                                    <!-- Upload Progress -->
                                    <div v-if="isUploading" class="space-y-2">
                                        <div
                                            class="flex justify-between text-sm"
                                        >
                                            <span>{{
                                                $t('Uploading...')
                                            }}</span>
                                            <span>{{ uploadProgress }}%</span>
                                        </div>
                                        <div
                                            class="h-2 overflow-hidden rounded-full bg-muted"
                                        >
                                            <div
                                                class="h-full bg-primary transition-all duration-300"
                                                :style="{
                                                    width: `${uploadProgress}%`,
                                                }"
                                            ></div>
                                        </div>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        <!-- Signing Details Card -->
                        <Card v-if="selectedFile">
                            <CardHeader>
                                <CardTitle class="flex items-center gap-2">
                                    <FileSignature class="h-5 w-5" />
                                    {{ $t('Signature Details') }}
                                </CardTitle>
                                <CardDescription>
                                    {{
                                        $t(
                                            'Add context information to your signature',
                                        )
                                    }}
                                </CardDescription>
                            </CardHeader>
                            <CardContent class="space-y-4">
                                <!-- Signing Reason -->
                                <div class="space-y-2">
                                    <Label for="signing_reason">{{
                                        $t('Reason for signing')
                                    }}</Label>
                                    <Textarea
                                        id="signing_reason"
                                        v-model="form.signing_reason"
                                        :placeholder="
                                            $t(
                                                'e.g., I approve this contract, I certify this document...',
                                            )
                                        "
                                        rows="3"
                                    />
                                    <p class="text-xs text-muted-foreground">
                                        {{
                                            $t(
                                                "Optional: Explain why you're signing this document",
                                            )
                                        }}
                                    </p>
                                </div>

                                <!-- Location & Contact -->
                                <div class="grid gap-4 md:grid-cols-2">
                                    <div class="space-y-2">
                                        <Label for="signing_location">{{
                                            $t('Location')
                                        }}</Label>
                                        <div class="relative">
                                            <MapPin
                                                class="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground"
                                            />
                                            <Input
                                                id="signing_location"
                                                v-model="form.signing_location"
                                                :placeholder="
                                                    $t('City, Country')
                                                "
                                                class="pl-9"
                                            />
                                        </div>
                                    </div>
                                    <div class="space-y-2">
                                        <Label for="contact_info">{{
                                            $t('Contact information')
                                        }}</Label>
                                        <Input
                                            id="contact_info"
                                            v-model="form.contact_info"
                                            :placeholder="$t('Email or phone')"
                                        />
                                    </div>
                                </div>

                                <!-- Signature Format avec guide -->
                                <div class="space-y-4">
                                    <div
                                        class="flex items-center justify-between"
                                    >
                                        <Label for="signature_format">{{
                                            $t('Signature format')
                                        }}</Label>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            class="gap-1"
                                            @click="
                                                showFormatGuide =
                                                    !showFormatGuide
                                            "
                                        >
                                            <HelpCircle class="h-4 w-4" />
                                            {{
                                                showFormatGuide
                                                    ? $t('Hide guide')
                                                    : $t('Show format guide')
                                            }}
                                        </Button>
                                    </div>

                                    <!-- Format Guide -->
                                    <div
                                        v-if="showFormatGuide"
                                        class="space-y-3 rounded-lg bg-muted/50 p-4"
                                    >
                                        <h4 class="text-sm font-medium">
                                            {{ $t('Choose the right format:') }}
                                        </h4>

                                        <div
                                            v-for="format in formatOptions"
                                            :key="format.value"
                                            class="flex items-start gap-3 rounded-lg border bg-background p-3"
                                            :class="{
                                                'border-primary':
                                                    recommendedFormat ===
                                                    format.value,
                                            }"
                                        >
                                            <div
                                                class="shrink-0 rounded bg-primary/10 p-2"
                                            >
                                                <component
                                                    :is="format.icon"
                                                    class="h-4 w-4 text-primary"
                                                />
                                            </div>
                                            <div class="flex-1">
                                                <div
                                                    class="flex items-center gap-2"
                                                >
                                                    <span class="font-medium">{{
                                                        format.label
                                                    }}</span>
                                                    <Badge
                                                        v-if="
                                                            recommendedFormat ===
                                                            format.value
                                                        "
                                                        variant="default"
                                                        class="text-xs"
                                                    >
                                                        {{
                                                            $t(
                                                                'Recommended for this file',
                                                            )
                                                        }}
                                                    </Badge>
                                                </div>
                                                <p
                                                    class="mt-1 text-sm text-muted-foreground"
                                                >
                                                    {{ format.longDescription }}
                                                </p>
                                                <p
                                                    class="mt-2 text-xs text-muted-foreground"
                                                >
                                                    <span class="font-medium">{{
                                                        $t('Best for:')
                                                    }}</span>
                                                    {{ format.useCases }}
                                                </p>
                                                <p
                                                    class="text-xs text-muted-foreground"
                                                >
                                                    <span class="font-medium">{{
                                                        $t('Compatibility:')
                                                    }}</span>
                                                    {{ format.compatibility }}
                                                </p>
                                            </div>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                @click="
                                                    form.signature_format =
                                                        format.value
                                                "
                                                :disabled="
                                                    form.signature_format ===
                                                    format.value
                                                "
                                            >
                                                {{
                                                    form.signature_format ===
                                                    format.value
                                                        ? $t('Selected')
                                                        : $t('Select')
                                                }}
                                            </Button>
                                        </div>
                                    </div>

                                    <!-- Format Selection -->
                                    <Select v-model="form.signature_format">
                                        <SelectTrigger>
                                            <SelectValue
                                                :placeholder="
                                                    $t('Select a format')
                                                "
                                            >
                                                <template
                                                    v-if="form.signature_format"
                                                >
                                                    <div
                                                        class="flex items-center gap-2"
                                                    >
                                                        <component
                                                            :is="
                                                                formatOptions.find(
                                                                    (f) =>
                                                                        f.value ===
                                                                        form.signature_format,
                                                                )?.icon
                                                            "
                                                            class="h-4 w-4"
                                                        />
                                                        {{
                                                            formatOptions.find(
                                                                (f) =>
                                                                    f.value ===
                                                                    form.signature_format,
                                                            )?.label
                                                        }}
                                                    </div>
                                                </template>
                                            </SelectValue>
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem
                                                v-for="format in formatOptions"
                                                :key="format.value"
                                                :value="format.value"
                                                class="py-3"
                                            >
                                                <div
                                                    class="flex items-start gap-3"
                                                >
                                                    <component
                                                        :is="format.icon"
                                                        class="mt-1 h-4 w-4 shrink-0"
                                                    />
                                                    <div>
                                                        <div
                                                            class="font-medium"
                                                        >
                                                            {{ format.label }}
                                                        </div>
                                                        <p
                                                            class="text-xs text-muted-foreground"
                                                        >
                                                            {{
                                                                format.description
                                                            }}
                                                        </p>
                                                    </div>
                                                </div>
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>

                                    <!-- Format Info Tooltip -->
                                    <HoverCard v-if="form.signature_format">
                                        <HoverCardTrigger as-child>
                                            <Button
                                                type="button"
                                                variant="link"
                                                size="sm"
                                                class="gap-1"
                                            >
                                                <Info class="h-4 w-4" />
                                                {{ $t('About this format') }}
                                            </Button>
                                        </HoverCardTrigger>
                                        <HoverCardContent class="w-80">
                                            <div class="space-y-2">
                                                <h4 class="font-medium">
                                                    {{
                                                        formatOptions.find(
                                                            (f) =>
                                                                f.value ===
                                                                form.signature_format,
                                                        )?.label
                                                    }}
                                                </h4>
                                                <p class="text-sm">
                                                    {{
                                                        formatOptions.find(
                                                            (f) =>
                                                                f.value ===
                                                                form.signature_format,
                                                        )?.longDescription
                                                    }}
                                                </p>
                                                <p
                                                    class="mt-2 text-sm font-medium"
                                                >
                                                    {{ $t('Use cases:') }}
                                                </p>
                                                <p class="text-sm">
                                                    {{
                                                        formatOptions.find(
                                                            (f) =>
                                                                f.value ===
                                                                form.signature_format,
                                                        )?.useCases
                                                    }}
                                                </p>
                                            </div>
                                        </HoverCardContent>
                                    </HoverCard>
                                </div>

                                <!-- Expiration & Visual Options -->
                                <div class="grid gap-4 md:grid-cols-2">
                                    <div class="space-y-2">
                                        <Label for="expires_in_days">{{
                                            $t('Valid for')
                                        }}</Label>
                                        <Select v-model="form.expires_in_days">
                                            <SelectTrigger>
                                                <SelectValue
                                                    :placeholder="
                                                        $t('Select expiration')
                                                    "
                                                />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem
                                                    v-for="option in expirationOptions"
                                                    :key="option.value"
                                                    :value="option.value"
                                                >
                                                    {{ option.label }}
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </div>

                                    <!-- Visual Signature Option (PDF only) -->
                                    <div
                                        v-if="
                                            selectedFile?.name
                                                .toLowerCase()
                                                .endsWith('.pdf')
                                        "
                                        class="flex items-center space-x-2 pt-8"
                                    >
                                        <Checkbox
                                            id="include_visual"
                                            v-model="form.include_visual"
                                        />
                                        <Label
                                            for="include_visual"
                                            class="cursor-pointer text-sm font-normal"
                                        >
                                            {{ $t('Include visual signature') }}
                                        </Label>
                                        <TooltipProvider>
                                            <Tooltip>
                                                <TooltipTrigger type="button">
                                                    <Info
                                                        class="h-4 w-4 text-muted-foreground"
                                                    />
                                                </TooltipTrigger>
                                                <TooltipContent>
                                                    <p class="max-w-xs">
                                                        {{
                                                            $t(
                                                                'Records where the signature should appear on the PDF. The PDF file itself is not modified.',
                                                            )
                                                        }}
                                                    </p>
                                                </TooltipContent>
                                            </Tooltip>
                                        </TooltipProvider>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>
                    </div>

                    <!-- Right Column - Key Selection & Summary (identique) -->
                    <div class="space-y-6">
                        <!-- Key Selection Card -->
                        <Card>
                            <CardHeader>
                                <CardTitle class="flex items-center gap-2">
                                    <KeyRound class="h-5 w-5" />
                                    {{ $t('Signing Key') }}
                                </CardTitle>
                                <CardDescription>
                                    {{ $t('Select the key pair to use') }}
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <div
                                    v-if="keys.length === 0"
                                    class="py-6 text-center"
                                >
                                    <div
                                        class="mb-3 inline-block rounded-full bg-muted p-3"
                                    >
                                        <KeyRound
                                            class="h-6 w-6 text-muted-foreground"
                                        />
                                    </div>
                                    <h3 class="mb-1 font-medium">
                                        {{ $t('No keys available') }}
                                    </h3>
                                    <p
                                        class="mb-4 text-sm text-muted-foreground"
                                    >
                                        {{
                                            $t(
                                                'You need to generate a key pair first',
                                            )
                                        }}
                                    </p>
                                    <Button as-child>
                                        <Link :href="keyRoutes.create.url()">
                                            {{ $t('Generate Key') }}
                                        </Link>
                                    </Button>
                                </div>

                                <div v-else class="space-y-3">
                                    <div
                                        v-for="key in keys"
                                        :key="key.id"
                                        class="relative flex cursor-pointer items-start rounded-lg border p-3 transition-colors"
                                        :class="{
                                            'border-primary bg-primary/5':
                                                form.key_pair_id === key.id,
                                            'border-border hover:border-muted-foreground/50':
                                                form.key_pair_id !== key.id,
                                        }"
                                        @click="form.key_pair_id = key.id"
                                    >
                                        <div class="flex-1">
                                            <div
                                                class="flex items-center gap-2"
                                            >
                                                <span class="font-medium">{{
                                                    key.key_name
                                                }}</span>
                                                <Badge
                                                    v-if="key.is_default"
                                                    variant="outline"
                                                    class="text-xs"
                                                >
                                                    {{ $t('Default') }}
                                                </Badge>
                                            </div>
                                            <div
                                                class="mt-1 flex items-center gap-2"
                                            >
                                                <Badge
                                                    :class="
                                                        getAlgorithmColor(
                                                            key.algorithm_used,
                                                        )
                                                    "
                                                >
                                                    {{ key.algorithm_used }}
                                                    {{ key.key_size }}
                                                </Badge>
                                                <span
                                                    class="text-xs text-muted-foreground"
                                                >
                                                    {{
                                                        key.fingerprint?.substring(
                                                            0,
                                                            12,
                                                        )
                                                    }}...
                                                </span>
                                            </div>
                                        </div>
                                        <div class="absolute top-3 right-3">
                                            <div
                                                v-if="
                                                    form.key_pair_id === key.id
                                                "
                                                class="flex h-5 w-5 items-center justify-center rounded-full bg-primary"
                                            >
                                                <CheckCircle2
                                                    class="h-3 w-3 text-white"
                                                />
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </CardContent>
                            <CardFooter
                                v-if="keys.length > 0"
                                class="border-t pt-6"
                            >
                                <Button
                                    variant="outline"
                                    as-child
                                    class="w-full"
                                >
                                    <Link :href="keyRoutes.create.url()">
                                        {{ $t('+ Generate New Key') }}
                                    </Link>
                                </Button>
                            </CardFooter>
                        </Card>

                        <!-- Summary Card -->
                        <Card v-if="selectedFile && form.key_pair_id">
                            <CardHeader>
                                <CardTitle>{{
                                    $t('Signature Summary')
                                }}</CardTitle>
                            </CardHeader>
                            <CardContent class="space-y-3">
                                <div class="flex justify-between text-sm">
                                    <span class="text-muted-foreground">{{
                                        $t('Document:')
                                    }}</span>
                                    <span
                                        class="max-w-[150px] truncate font-medium"
                                        >{{ selectedFile.name }}</span
                                    >
                                </div>
                                <div class="flex justify-between text-sm">
                                    <span class="text-muted-foreground">{{
                                        $t('Signing key:')
                                    }}</span>
                                    <span class="font-medium">{{
                                        keys.find(
                                            (k) => k.id === form.key_pair_id,
                                        )?.key_name
                                    }}</span>
                                </div>
                                <div class="flex justify-between text-sm">
                                    <span class="text-muted-foreground">{{
                                        $t('Format:')
                                    }}</span>
                                    <span class="font-medium">{{
                                        formatOptions.find(
                                            (f) =>
                                                f.value ===
                                                form.signature_format,
                                        )?.label
                                    }}</span>
                                </div>
                                <div
                                    v-if="form.signature_format === 'pdf'"
                                    class="flex justify-between text-sm"
                                >
                                    <span class="text-muted-foreground">{{
                                        $t('Visual signature:')
                                    }}</span>
                                    <span class="font-medium">{{
                                        form.include_visual
                                            ? $t('Yes')
                                            : $t('No')
                                    }}</span>
                                </div>
                                <div class="flex justify-between text-sm">
                                    <span class="text-muted-foreground">{{
                                        $t('Expires:')
                                    }}</span>
                                    <span class="font-medium">
                                        {{
                                            form.expires_in_days === 0
                                                ? $t('Never')
                                                : $tc(
                                                      'in :count day|in :count days',
                                                      form.expires_in_days,
                                                  )
                                        }}
                                    </span>
                                </div>
                                <div
                                    v-if="form.signing_location"
                                    class="flex justify-between text-sm"
                                >
                                    <span class="text-muted-foreground">{{
                                        $t('Location:')
                                    }}</span>
                                    <span class="font-medium">{{
                                        form.signing_location
                                    }}</span>
                                </div>
                            </CardContent>
                            <CardFooter>
                                <Button
                                    type="submit"
                                    class="w-full"
                                    :disabled="
                                        form.processing ||
                                        !selectedFile ||
                                        !form.key_pair_id ||
                                        !form.signature_format
                                    "
                                >
                                    <Loader2
                                        v-if="form.processing"
                                        class="mr-2 h-4 w-4 animate-spin"
                                    />
                                    <FileSignature
                                        v-else
                                        class="mr-2 h-4 w-4"
                                    />
                                    {{
                                        form.processing
                                            ? $t('Signing...')
                                            : $t('Sign Document')
                                    }}
                                </Button>
                            </CardFooter>
                        </Card>

                        <!-- Info Alert -->
                        <Alert v-if="!selectedFile">
                            <Info class="h-4 w-4" />
                            <AlertTitle>{{ $t('Ready to sign') }}</AlertTitle>
                            <AlertDescription>
                                {{
                                    $t(
                                        "Upload a document to start the signing process. We'll recommend the best format for your file.",
                                    )
                                }}
                            </AlertDescription>
                        </Alert>
                    </div>
                </div>
            </form>
        </div>
    </AppLayout>
</template>

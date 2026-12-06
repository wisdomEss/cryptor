<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    Shield,
    KeyRound,
    FileSignature,
    Eye,
    Lock,
    Clock,
    Users,
    Menu,
    X,
    Mail,
    MapPin,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import LanguageSwitcher from '@/components/LanguageSwitcher.vue';
import LegalNotice from '@/components/LegalNotice.vue';
import ThemeSwitcher from '@/components/ThemeSwitcher.vue';
import { t } from '@/lib/i18n';
import { dashboard, login, register } from '@/routes';
import verificationRoutes from '@/routes/verifications';

defineProps<{
    canRegister: boolean;
    /** Coordonnées configurées sur le serveur (CRYPTOR_CONTACT_*), absentes par défaut. */
    contact: { email: string; location: string | null } | null;
}>();

const isMenuOpen = ref(false);

const toggleMenu = () => {
    isMenuOpen.value = !isMenuOpen.value;
};

const features = computed(() => [
    {
        icon: KeyRound,
        title: t('Key generation'),
        description: t('Secure RSA and ECDSA key pairs.'),
    },
    {
        icon: FileSignature,
        title: t('Document signing'),
        description: t('Digital signatures compatible with PKCS#7 and CMS.'),
    },
    {
        icon: Eye,
        title: t('Verify a document'),
        description: t('Check authenticity without an account.'),
    },
    {
        icon: Lock,
        title: t('Security'),
        description: t('Encrypted private keys and protected storage.'),
    },
    {
        icon: Clock,
        title: t('Timestamp'),
        description: t('The signing date is recorded with every signature.'),
    },
    {
        icon: Users,
        title: t('Centralized management'),
        description: t('A dashboard to manage keys and signatures.'),
    },
]);
</script>

<template>
    <Head :title="$t('Cryptor - Digital Signature')" />

    <div class="flex min-h-screen flex-col bg-white dark:bg-gray-950">
        <!-- ================= NAVBAR ================= -->
        <nav
            class="fixed top-0 z-50 w-full border-b border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-950"
        >
            <div
                class="mx-auto flex h-16 max-w-7xl items-center justify-between px-4"
            >
                <!-- <div class="flex items-center gap-2">
            <Shield class="h-7 w-7 text-gray-800 dark:text-white" />
            <span class="font-semibold text-lg text-gray-800 dark:text-white">Cryptor</span>
        </div> -->
                <Link href="/" class="flex items-center gap-2">
                    <Shield class="h-7 w-7 text-gray-800 dark:text-white" />
                    <span
                        class="text-lg font-semibold text-gray-800 dark:text-white"
                    >
                        Cryptor
                    </span>
                </Link>

                <div class="hidden items-center gap-8 md:flex">
                    <a
                        href="#home"
                        class="text-sm text-gray-600 hover:text-black dark:text-gray-300 dark:hover:text-white"
                        >{{ $t('Home') }}</a
                    >
                    <a
                        href="#features"
                        class="text-sm text-gray-600 hover:text-black dark:text-gray-300 dark:hover:text-white"
                        >{{ $t('Features') }}</a
                    >
                    <a
                        v-if="contact"
                        href="#contact"
                        class="text-sm text-gray-600 hover:text-black dark:text-gray-300 dark:hover:text-white"
                        >{{ $t('Contact') }}</a
                    >
                </div>

                <div class="hidden items-center gap-4 md:flex">
                    <Link
                        :href="verificationRoutes.public.url()"
                        class="text-sm text-gray-600 hover:text-black dark:text-gray-300 dark:hover:text-white"
                    >
                        {{ $t('Verify a document') }}
                    </Link>

                    <template v-if="$page.props.auth?.user">
                        <Link
                            :href="dashboard.url()"
                            class="rounded-lg bg-gray-900 px-4 py-2 text-sm text-white dark:bg-white dark:text-black"
                        >
                            {{ $t('Dashboard') }}
                        </Link>
                    </template>

                    <template v-else>
                        <Link
                            :href="login.url()"
                            class="text-sm text-gray-600 dark:text-gray-300"
                        >
                            {{ $t('Log in') }}
                        </Link>
                        <Link
                            v-if="canRegister"
                            :href="register.url()"
                            class="rounded-lg bg-gray-900 px-4 py-2 text-sm text-white dark:bg-white dark:text-black"
                        >
                            {{ $t('Register') }}
                        </Link>
                    </template>
                </div>

                <div class="flex items-center gap-2">
                    <LanguageSwitcher />
                    <ThemeSwitcher />
                    <button
                        type="button"
                        class="md:hidden"
                        :aria-expanded="isMenuOpen"
                        :aria-label="$t('Menu')"
                        @click="toggleMenu"
                    >
                        <Menu v-if="!isMenuOpen" class="h-6 w-6" />
                        <X v-else class="h-6 w-6" />
                    </button>
                </div>
            </div>

            <!-- Menu mobile (le bouton ci-dessus l'ouvre ; un lien le referme) -->
            <div
                v-if="isMenuOpen"
                class="flex flex-col gap-4 border-t border-gray-200 px-4 py-4 md:hidden dark:border-gray-800"
                @click="isMenuOpen = false"
            >
                <a
                    href="#home"
                    class="text-sm text-gray-600 hover:text-black dark:text-gray-300 dark:hover:text-white"
                    >{{ $t('Home') }}</a
                >
                <a
                    href="#features"
                    class="text-sm text-gray-600 hover:text-black dark:text-gray-300 dark:hover:text-white"
                    >{{ $t('Features') }}</a
                >
                <a
                    v-if="contact"
                    href="#contact"
                    class="text-sm text-gray-600 hover:text-black dark:text-gray-300 dark:hover:text-white"
                    >{{ $t('Contact') }}</a
                >
                <Link
                    :href="verificationRoutes.public.url()"
                    class="text-sm text-gray-600 hover:text-black dark:text-gray-300 dark:hover:text-white"
                    >{{ $t('Verify a document') }}</Link
                >
                <Link
                    v-if="$page.props.auth?.user"
                    :href="dashboard.url()"
                    class="text-sm text-gray-600 hover:text-black dark:text-gray-300 dark:hover:text-white"
                    >{{ $t('Dashboard') }}</Link
                >
                <template v-else>
                    <Link
                        :href="login.url()"
                        class="text-sm text-gray-600 hover:text-black dark:text-gray-300 dark:hover:text-white"
                        >{{ $t('Log in') }}</Link
                    >
                    <Link
                        v-if="canRegister"
                        :href="register.url()"
                        class="text-sm text-gray-600 hover:text-black dark:text-gray-300 dark:hover:text-white"
                        >{{ $t('Register') }}</Link
                    >
                </template>
            </div>
        </nav>

        <!-- ================= HERO ================= -->
        <section id="home" class="px-4 pt-32 pb-20 text-center">
            <h1
                class="text-4xl font-bold text-gray-900 sm:text-5xl dark:text-white"
            >
                {{ $t('Digital Signature Platform') }}
            </h1>

            <p class="mx-auto mt-6 max-w-2xl text-gray-600 dark:text-gray-300">
                {{
                    $t(
                        'Generate your cryptographic keys, sign your documents and check their authenticity securely.',
                    )
                }}
            </p>

            <div class="mt-10 flex flex-wrap justify-center gap-4">
                <template v-if="$page.props.auth?.user">
                    <Link
                        :href="dashboard.url()"
                        class="rounded-lg bg-gray-900 px-6 py-3 text-white dark:bg-white dark:text-black"
                    >
                        {{ $t('Go to the dashboard') }}
                    </Link>
                </template>

                <template v-else>
                    <Link
                        :href="login.url()"
                        class="rounded-lg bg-gray-900 px-6 py-3 text-white dark:bg-white dark:text-black"
                    >
                        {{ $t('Log in') }}
                    </Link>
                    <Link
                        v-if="canRegister"
                        :href="register.url()"
                        class="rounded-lg border border-gray-300 px-6 py-3 dark:border-gray-700"
                    >
                        {{ $t('Register') }}
                    </Link>
                </template>

                <Link
                    :href="verificationRoutes.public.url()"
                    class="rounded-lg border border-gray-300 px-6 py-3 dark:border-gray-700"
                >
                    {{ $t('Verify a document') }}
                </Link>
            </div>
        </section>

        <!-- ================= FEATURES ================= -->
        <section id="features" class="bg-gray-50 px-4 py-20 dark:bg-gray-900">
            <div class="mx-auto max-w-7xl">
                <h2
                    class="text-center text-3xl font-bold text-gray-900 dark:text-white"
                >
                    {{ $t('Features') }}
                </h2>

                <div class="mt-16 grid gap-8 sm:grid-cols-2 lg:grid-cols-3">
                    <div
                        v-for="feature in features"
                        :key="feature.title"
                        class="rounded-xl border border-gray-200 bg-white p-6 dark:border-gray-800 dark:bg-gray-950"
                    >
                        <component
                            :is="feature.icon"
                            class="mb-4 h-6 w-6 text-gray-700 dark:text-gray-300"
                        />

                        <h3 class="font-semibold text-gray-900 dark:text-white">
                            {{ feature.title }}
                        </h3>

                        <p
                            class="mt-2 text-sm text-gray-600 dark:text-gray-400"
                        >
                            {{ feature.description }}
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- ================= WHY ================= -->
        <section class="bg-white px-4 py-20 dark:bg-gray-950">
            <div class="mx-auto max-w-5xl text-center">
                <h2 class="text-3xl font-bold text-gray-900 dark:text-white">
                    {{ $t('Why use a digital signature?') }}
                </h2>

                <p class="mt-6 text-gray-600 dark:text-gray-300">
                    {{
                        $t(
                            'A digital signature shows who signed an electronic document and that it has not changed since. Unlike a scanned signature, it relies on cryptographic mechanisms.',
                        )
                    }}
                </p>

                <div class="mt-12 grid gap-8 text-left md:grid-cols-3">
                    <div>
                        <h3
                            class="mb-2 font-semibold text-gray-900 dark:text-white"
                        >
                            {{ $t('Authenticity') }}
                        </h3>
                        <p class="text-gray-600 dark:text-gray-400">
                            {{
                                $t(
                                    'Links the signature to the signer’s key, through an X.509 certificate issued by the platform.',
                                )
                            }}
                        </p>
                    </div>

                    <div>
                        <h3
                            class="mb-2 font-semibold text-gray-900 dark:text-white"
                        >
                            {{ $t('Integrity') }}
                        </h3>
                        <p class="text-gray-600 dark:text-gray-400">
                            {{
                                $t(
                                    'Any change to the document invalidates the signature.',
                                )
                            }}
                        </p>
                    </div>

                    <div>
                        <h3
                            class="mb-2 font-semibold text-gray-900 dark:text-gray-400"
                        >
                            {{ $t('Proof of origin') }}
                        </h3>
                        <p class="text-gray-600 dark:text-gray-400">
                            {{
                                $t(
                                    'Only the holder of the private key can produce the signature.',
                                )
                            }}
                        </p>
                    </div>
                </div>
            </div>
        </section>
        <!-- ================= PROCESS ================= -->
        <section class="bg-gray-50 px-4 py-20 dark:bg-gray-900">
            <div class="mx-auto max-w-6xl">
                <h2
                    class="text-center text-3xl font-bold text-gray-900 dark:text-white"
                >
                    {{ $t('How does it work?') }}
                </h2>

                <div class="mt-16 grid gap-8 text-center md:grid-cols-4">
                    <div>
                        <div
                            class="text-2xl font-bold text-gray-900 dark:text-white"
                        >
                            1
                        </div>
                        <p class="mt-3 text-gray-600 dark:text-gray-400">
                            {{ $t('A cryptographic key pair is generated.') }}
                        </p>
                    </div>

                    <div>
                        <div
                            class="text-2xl font-bold text-gray-900 dark:text-white"
                        >
                            2
                        </div>
                        <p class="mt-3 text-gray-600 dark:text-gray-400">
                            {{ $t('An X.509 certificate is created.') }}
                        </p>
                    </div>

                    <div>
                        <div
                            class="text-2xl font-bold text-gray-900 dark:text-white"
                        >
                            3
                        </div>
                        <p class="mt-3 text-gray-600 dark:text-gray-400">
                            {{
                                $t('The document is signed with PKCS#7 / CMS.')
                            }}
                        </p>
                    </div>

                    <div>
                        <div
                            class="text-2xl font-bold text-gray-900 dark:text-white"
                        >
                            4
                        </div>
                        <p class="mt-3 text-gray-600 dark:text-gray-400">
                            {{
                                $t(
                                    'The signature is verified cryptographically.',
                                )
                            }}
                        </p>
                    </div>
                </div>
            </div>
        </section>
        <!-- ================= STANDARDS ================= -->
        <section class="bg-white px-4 py-20 dark:bg-gray-950">
            <div class="mx-auto max-w-5xl text-center">
                <h2 class="text-3xl font-bold text-gray-900 dark:text-white">
                    {{ $t('Standards used') }}
                </h2>

                <p class="mt-6 text-gray-600 dark:text-gray-300">
                    {{
                        $t(
                            'The platform relies on internationally recognized cryptographic standards.',
                        )
                    }}
                </p>

                <div class="mt-12 grid gap-8 text-left md:grid-cols-2">
                    <ul class="space-y-3 text-gray-600 dark:text-gray-400">
                        <li>
                            <span aria-hidden="true">• </span
                            >{{ $t('X.509 certificates') }}
                        </li>
                        <li>
                            <span aria-hidden="true">• </span
                            >{{ $t('PKCS#7 / CMS signatures') }}
                        </li>
                        <li>
                            <span aria-hidden="true">• </span>RSA 2048 / 4096
                            bits
                        </li>
                        <li><span aria-hidden="true">• </span>ECDSA</li>
                    </ul>

                    <ul class="space-y-3 text-gray-600 dark:text-gray-400">
                        <li>
                            <span aria-hidden="true">• </span
                            >{{ $t('SHA-256 hashing') }}
                        </li>
                        <li>
                            <span aria-hidden="true">• </span
                            >{{ $t('AES-256 encryption') }}
                        </li>
                        <li>
                            <span aria-hidden="true">• </span
                            >{{ $t('RFC 3161 timestamping (optional)') }}
                        </li>
                        <li>
                            <span aria-hidden="true">• </span
                            >{{ $t('Independent verification') }}
                        </li>
                    </ul>
                </div>
            </div>
        </section>

        <!-- ================= USE CASES ================= -->
        <section class="bg-gray-50 px-4 py-20 dark:bg-gray-900">
            <div class="mx-auto max-w-6xl text-center">
                <h2 class="text-3xl font-bold text-gray-900 dark:text-white">
                    {{ $t('Use cases') }}
                </h2>

                <div class="mt-12 grid gap-8 text-left md:grid-cols-3">
                    <div>
                        <h3
                            class="mb-2 font-semibold text-gray-900 dark:text-white"
                        >
                            {{ $t('Academic documents') }}
                        </h3>
                        <p class="text-gray-600 dark:text-gray-400">
                            {{
                                $t(
                                    'Signing of attestations, certificates and other documents.',
                                )
                            }}
                        </p>
                    </div>

                    <div>
                        <h3
                            class="mb-2 font-semibold text-gray-900 dark:text-white"
                        >
                            {{ $t('Digital contracts') }}
                        </h3>
                        <p class="text-gray-600 dark:text-gray-400">
                            {{
                                $t(
                                    'Electronic signing of contracts and agreements.',
                                )
                            }}
                        </p>
                    </div>

                    <div>
                        <h3
                            class="mb-2 font-semibold text-gray-900 dark:text-white"
                        >
                            {{ $t('Integrity proof') }}
                        </h3>
                        <p class="text-gray-600 dark:text-gray-400">
                            {{
                                $t(
                                    'Check at any time that a document you keep has not changed.',
                                )
                            }}
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- ================= CONTACT ================= -->
        <section v-if="contact" id="contact" class="px-4 py-20">
            <div class="mx-auto grid max-w-6xl gap-12 md:grid-cols-2">
                <!-- Infos -->
                <div>
                    <h2
                        class="text-3xl font-bold text-gray-900 dark:text-white"
                    >
                        {{ $t('Contact') }}
                    </h2>
                    <p class="mt-4 text-gray-600 dark:text-gray-300">
                        {{
                            $t(
                                'For any question about using the platform or its security.',
                            )
                        }}
                    </p>

                    <div
                        class="mt-8 space-y-4 text-gray-600 dark:text-gray-300"
                    >
                        <a
                            :href="`mailto:${contact.email}`"
                            class="flex items-center gap-3 hover:text-black dark:hover:text-white"
                        >
                            <Mail class="h-5 w-5" />
                            {{ contact.email }}
                        </a>

                        <div
                            v-if="contact.location"
                            class="flex items-center gap-3"
                        >
                            <MapPin class="h-5 w-5" />
                            {{ contact.location }}
                        </div>
                    </div>
                </div>

                <!-- Écrire : ouvre la messagerie du visiteur (aucun message ne transite par le serveur) -->
                <div
                    class="flex flex-col items-start justify-center gap-4 rounded-xl border border-gray-200 bg-white p-6 dark:border-gray-800 dark:bg-gray-900"
                >
                    <p class="text-gray-600 dark:text-gray-300">
                        {{ $t('Write to us from your usual email client.') }}
                    </p>
                    <a
                        :href="`mailto:${contact.email}`"
                        class="inline-flex items-center gap-2 rounded-lg bg-gray-900 px-4 py-2 text-white dark:bg-white dark:text-black"
                    >
                        <Mail class="h-4 w-4" />
                        {{ $t('Send an email') }}
                    </a>
                </div>
            </div>
        </section>

        <!-- ================= FOOTER ================= -->
        <footer
            class="mt-auto border-t border-gray-200 bg-gray-100 dark:border-gray-800 dark:bg-gray-900"
        >
            <div
                class="mx-auto grid max-w-7xl gap-8 px-4 py-12 text-sm md:grid-cols-3"
            >
                <div>
                    <div class="mb-4 flex items-center gap-2">
                        <Shield class="h-6 w-6" />
                        <span class="font-semibold">Cryptor</span>
                    </div>
                    <p class="text-gray-600 dark:text-gray-400">
                        {{
                            $t(
                                'An academic platform for secure digital signatures.',
                            )
                        }}
                    </p>
                </div>

                <div>
                    <h4
                        class="mb-3 font-semibold text-gray-900 dark:text-white"
                    >
                        {{ $t('Navigation') }}
                    </h4>
                    <ul class="space-y-2 text-gray-600 dark:text-gray-400">
                        <li>
                            <a href="#features">{{ $t('Features') }}</a>
                        </li>
                        <li>
                            <Link :href="verificationRoutes.public.url()">{{
                                $t('Verify a document')
                            }}</Link>
                        </li>
                        <li v-if="contact">
                            <a href="#contact">{{ $t('Contact') }}</a>
                        </li>
                    </ul>
                </div>

                <div>
                    <h4
                        class="mb-3 font-semibold text-gray-900 dark:text-white"
                    >
                        {{ $t('Security') }}
                    </h4>
                    <ul class="space-y-2 text-gray-600 dark:text-gray-400">
                        <li>{{ $t('AES-256 encryption') }}</li>
                        <li>{{ $t('X.509 certificates') }}</li>
                        <li>{{ $t('RFC 3161 timestamping (optional)') }}</li>
                    </ul>
                </div>
            </div>

            <div
                class="space-y-4 border-t border-gray-200 px-4 py-6 text-center text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400"
            >
                <LegalNotice />
                <p>
                    © {{ new Date().getFullYear() }} Cryptor —
                    {{ $t('All rights reserved.') }}
                </p>
            </div>
        </footer>
    </div>
</template>

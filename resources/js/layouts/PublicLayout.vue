<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Menu, Shield, X } from 'lucide-vue-next';
import { onUnmounted, ref } from 'vue';

import LanguageSwitcher from '@/components/LanguageSwitcher.vue';
import LegalNotice from '@/components/LegalNotice.vue';
import ThemeSwitcher from '@/components/ThemeSwitcher.vue';
import { dashboard, home, login, register } from '@/routes';
import verificationRoutes from '@/routes/verifications';

/**
 * Cadre des pages publiques (sans compte) : vérification publique, liste de révocation.
 * En-tête avec menu mobile, sélecteurs de langue et de thème, pied de page.
 */
const isMenuOpen = ref(false);

// Le menu mobile se referme à chaque changement de page.
const stop = router.on('navigate', () => {
    isMenuOpen.value = false;
});
onUnmounted(stop);

const linkClass =
    'text-sm text-gray-600 hover:text-black dark:text-gray-300 dark:hover:text-white';
</script>

<template>
    <div class="flex min-h-screen flex-col bg-white dark:bg-gray-950">
        <nav
            class="fixed top-0 z-50 w-full border-b border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-950"
        >
            <div
                class="mx-auto flex h-16 max-w-7xl items-center justify-between px-4"
            >
                <Link :href="home()" class="flex items-center gap-2">
                    <Shield class="h-7 w-7 text-gray-800 dark:text-white" />
                    <span
                        class="text-lg font-semibold text-gray-800 dark:text-white"
                        >Cryptor</span
                    >
                </Link>

                <div class="hidden items-center gap-8 md:flex">
                    <Link :href="home()" :class="linkClass">{{
                        $t('Home')
                    }}</Link>
                    <Link
                        :href="verificationRoutes.public.url()"
                        :class="linkClass"
                        >{{ $t('Verify a document') }}</Link
                    >
                    <Link
                        v-if="$page.props.contact"
                        href="/#contact"
                        :class="linkClass"
                        >{{ $t('Contact') }}</Link
                    >
                </div>

                <div class="hidden items-center gap-4 md:flex">
                    <Link
                        v-if="$page.props.auth?.user"
                        :href="dashboard.url()"
                        class="rounded-lg bg-gray-900 px-4 py-2 text-sm text-white dark:bg-white dark:text-black"
                    >
                        {{ $t('Dashboard') }}
                    </Link>
                    <template v-else>
                        <Link :href="login.url()" :class="linkClass">
                            {{ $t('Log in') }}
                        </Link>
                        <Link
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
                        @click="isMenuOpen = !isMenuOpen"
                    >
                        <Menu v-if="!isMenuOpen" class="h-6 w-6" />
                        <X v-else class="h-6 w-6" />
                    </button>
                </div>
            </div>

            <!-- Menu mobile -->
            <div
                v-if="isMenuOpen"
                class="flex flex-col gap-4 border-t border-gray-200 px-4 py-4 md:hidden dark:border-gray-800"
            >
                <Link :href="home()" :class="linkClass">{{ $t('Home') }}</Link>
                <Link
                    :href="verificationRoutes.public.url()"
                    :class="linkClass"
                    >{{ $t('Verify a document') }}</Link
                >
                <Link
                    v-if="$page.props.contact"
                    href="/#contact"
                    :class="linkClass"
                    >{{ $t('Contact') }}</Link
                >
                <Link
                    v-if="$page.props.auth?.user"
                    :href="dashboard.url()"
                    :class="linkClass"
                    >{{ $t('Dashboard') }}</Link
                >
                <template v-else>
                    <Link :href="login.url()" :class="linkClass">{{
                        $t('Log in')
                    }}</Link>
                    <Link :href="register.url()" :class="linkClass">{{
                        $t('Register')
                    }}</Link>
                </template>
            </div>
        </nav>

        <main class="flex-1 px-4 pt-24 pb-20">
            <slot />
        </main>

        <footer
            class="mt-auto border-t border-gray-200 bg-gray-50 dark:border-gray-800 dark:bg-gray-900"
        >
            <div
                class="mx-auto max-w-7xl space-y-5 px-4 py-8 text-center text-sm text-gray-600 dark:text-gray-400"
            >
                <LegalNotice />
                <p>
                    © {{ new Date().getFullYear() }} Cryptor —
                    {{ $t('Public verification of digital signatures.') }}
                </p>
            </div>
        </footer>
    </div>
</template>

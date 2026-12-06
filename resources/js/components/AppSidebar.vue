<!-- resources/js/layouts/AppSidebar.vue -->
<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    LayoutGrid,
    KeyRound,
    Upload,
    PenTool,
    ShieldCheck,
    History,
    Signature,
    MessageCircle,
} from 'lucide-vue-next';
import { computed } from 'vue';

import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { t } from '@/lib/i18n';
import { dashboard } from '@/routes';
import keyRoutes from '@/routes/keys';
import signatureRoutes from '@/routes/signatures';
import verificationRoutes from '@/routes/verifications';
import { type NavItem } from '@/types';
import AppLogo from './AppLogo.vue';

const mainNavItems = computed<NavItem[]>(() => [
    {
        title: t('Dashboard'),
        href: dashboard.url(),
        icon: LayoutGrid,
    },

    // ===== KEYS =====
    {
        title: t('Keys'),
        href: '#',
        icon: KeyRound,
        children: [
            {
                title: t('My Keys'),
                href: keyRoutes.index.url(),
                icon: KeyRound,
            },
            {
                title: t('Create Key'),
                href: keyRoutes.create.url(),
                icon: Upload,
            },
            // {
            //     title: 'Revoked Keys',
            //     href: keyRoutes.revoked.url(),
            //     icon: Ban,
            // },
        ],
    },

    // ===== SIGNATURES =====
    {
        title: t('Signatures'),
        href: '#',
        icon: PenTool,
        children: [
            {
                title: t('My Signatures'),
                href: signatureRoutes.index.url(),
                icon: PenTool,
            },
            {
                title: t('Sign'),
                href: signatureRoutes.create.url(),
                icon: Signature,
            },
        ],
    },

    // ===== VERIFICATION =====
    {
        title: t('Verification'),
        href: '#',
        icon: ShieldCheck,
        children: [
            {
                title: t('History'),
                href: verificationRoutes.index.url(),
                icon: History,
            },
            {
                title: t('Verify File'),
                href: verificationRoutes.create.url(),
                icon: ShieldCheck,
            },
        ],
    },
]);

// Lien de contact seulement si l'instance a configuré une adresse (CRYPTOR_CONTACT_EMAIL).
const page = usePage();
const footerNavItems = computed<NavItem[]>(() => {
    const contact = page.props.contact;

    return contact
        ? [
              {
                  title: t('Contact Us'),
                  href: `mailto:${contact.email}`,
                  icon: MessageCircle,
              },
          ]
        : [];
});
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard.url()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>

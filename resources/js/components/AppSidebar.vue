<!-- resources/js/layouts/AppSidebar.vue -->
<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    BookOpen,
    LayoutGrid,
    KeyRound,
    Upload,
    PenTool,
    ShieldCheck,
    History,
    Signature,
    MessageCircle,
} from 'lucide-vue-next';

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
import { dashboard } from '@/routes';
import keyRoutes from '@/routes/keys';
import signatureRoutes from '@/routes/signatures';
import verificationRoutes from '@/routes/verifications';
import { type NavItem } from '@/types';
import AppLogo from './AppLogo.vue';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard.url(),
        icon: LayoutGrid,
    },

    // ===== KEYS =====
    {
        title: 'Keys',
        href: '#',
        icon: KeyRound,
        children: [
            {
                title: 'My Keys',
                href: keyRoutes.index.url(),
                icon: KeyRound,
            },
            {
                title: 'Create Key',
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
        title: 'Signatures',
        href: '#',
        icon: PenTool,
        children: [
            {
                title: 'My Signatures',
                href: signatureRoutes.index.url(),
                icon: PenTool,
            },
            {
                title: 'Sign',
                href: signatureRoutes.create.url(),
                icon: Signature,
            },
        ],
    },

    // ===== VERIFICATION =====
    {
        title: 'Verification',
        href: '#',
        icon: ShieldCheck,
        children: [
            {
                title: 'History',
                href: verificationRoutes.index.url(),
                icon: History,
            },
            {
                title: 'Verify File',
                href: verificationRoutes.create.url(),
                icon: ShieldCheck,
            },
        ],
    },
];

const footerNavItems: NavItem[] = [
    {
        title: 'Contact Us',
        href: 'mailto:ewisdommoukpe@gmail.com',
        icon: MessageCircle,
    },
    {
        title: 'Documentation',
        href: 'https://laravel.com/docs/starter-kits#vue',
        icon: BookOpen,
    },
];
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

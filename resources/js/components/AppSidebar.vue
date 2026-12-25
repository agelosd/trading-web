<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    Bot,
    FolderGit2,
    History,
    LayoutGrid,
    ListOrdered,
    ShieldCheck,
    TrendingUp,
    Wallet,
} from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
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
import {
    dashboard,
    history,
    instances,
    orders,
    positions,
    protection,
    strategy,
} from '@/routes';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    { title: 'Overview', href: dashboard(), icon: LayoutGrid },
    { title: 'Strategy', href: strategy(), icon: TrendingUp },
    { title: 'Protection', href: protection(), icon: ShieldCheck },
    { title: 'Instances', href: instances(), icon: Bot },
    { title: 'Positions', href: positions(), icon: Wallet },
    { title: 'Orders', href: orders(), icon: ListOrdered },
    { title: 'History', href: history(), icon: History },
];

const footerNavItems: NavItem[] = [
    {
        title: 'Repository',
        href: 'https://github.com/agelosd/trading-web',
        icon: FolderGit2,
    },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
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

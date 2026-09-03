<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    Award,
    BookOpen,
    Camera,
    FolderGit2,
    Frame,
    Images,
    LayoutGrid,
    Medal,
    Trophy,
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
import { awards, dashboard, feed, leaderboard } from '@/routes';
import {
    points as challengePoints,
    today as challengeToday,
} from '@/routes/challenge';
import { index as exhibitionsIndex } from '@/routes/exhibitions';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: "Today's challenge",
        href: challengeToday(),
        icon: Camera,
    },
    {
        title: 'Points',
        href: challengePoints(),
        icon: Trophy,
    },
    {
        title: 'Today',
        href: feed(),
        icon: Images,
    },
    {
        title: 'Leaderboard',
        href: leaderboard(),
        icon: Medal,
    },
    {
        title: 'Exhibitions',
        href: exhibitionsIndex(),
        icon: Frame,
    },
    {
        title: 'Awards',
        href: awards(),
        icon: Award,
    },
];

const footerNavItems: NavItem[] = [
    {
        title: 'Repository',
        href: 'https://github.com/laravel/vue-starter-kit',
        icon: FolderGit2,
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

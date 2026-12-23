<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    House,
    Landmark,
    Settings,
    ShieldCheck,
    Book,
    ChartColumn,
    CircleDot,
    Tags,
    UserRound,
    Users,
    ListTodo,
    MessagesSquare,
    Trash2,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import WorkspaceSwitcher from '@/components/WorkspaceSwitcher.vue';
import { t } from '@/i18n';
import { dashboard } from '@/routes';
import { edit, show } from '@/routes/workspaces';
import { index as affairs } from '@/routes/workspaces/affairs';
import { index as circles } from '@/routes/workspaces/circles';
import { index as labels } from '@/routes/workspaces/labels';
import { index as members } from '@/routes/workspaces/members';
import { index as people } from '@/routes/workspaces/people';
import { index as results } from '@/routes/workspaces/results';
import { index as tasks } from '@/routes/workspaces/tasks';
import { index as conversations } from '@/routes/workspaces/conversations';
import { index as trash } from '@/routes/workspaces/trash';
import type { NavItem } from '@/types';

const page = usePage();

const mainNavItems = computed<NavItem[]>(() => {
    const workspace = page.props.currentWorkspace;

    if (!workspace) {
        return [];
    }

    const items: NavItem[] = [
        { title: t('nav.dashboard'), href: show(workspace.slug), icon: House },
        {
            title: t('nav.affairs'),
            href: affairs(workspace.slug),
            icon: Landmark,
        },
        {
            title: t('nav.results'),
            href: results(workspace.slug),
            icon: ChartColumn,
        },
        { title: t('nav.tasks'), href: tasks(workspace.slug), icon: ListTodo },
        {
            title: t('nav.conversations'),
            href: conversations(workspace.slug),
            icon: MessagesSquare,
        },
        { title: t('nav.labels'), href: labels(workspace.slug), icon: Tags },
        {
            title: t('nav.people'),
            href: people(workspace.slug),
            icon: UserRound,
        },
        { title: t('nav.members'), href: members(workspace.slug), icon: Users },
    ];

    // The trash (D-111): for those who may restore.
    if (workspace.role === 'owner' || workspace.role === 'editor') {
        items.push({
            title: t('nav.trash'),
            href: trash(workspace.slug),
            icon: Trash2,
        });
    }

    // Kommissionsarbeit (D-102): only when the workspace has it on.
    if (workspace.committeeWork) {
        items.push({
            title: t('nav.circles'),
            href: circles(workspace.slug),
            icon: CircleDot,
        });
    }

    if (workspace.can.update) {
        items.push({
            title: t('nav.workspaceSettings'),
            href: edit(workspace.slug),
            icon: Settings,
        });
    }

    return items;
});

const isSuperAdmin = computed(
    () => page.props.auth.user?.is_super_admin === true,
);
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
            <WorkspaceSwitcher />
        </SidebarHeader>

        <SidebarContent>
            <NavMain v-if="mainNavItems.length > 0" :items="mainNavItems" />

            <SidebarGroup class="mt-auto px-2 py-0">
                <SidebarMenu>
                    <SidebarMenuItem v-if="isSuperAdmin">
                        <SidebarMenuButton as-child :tooltip="$t('nav.admin')">
                            <a href="/admin">
                                <ShieldCheck />
                                <span>{{ $t('nav.admin') }}</span>
                            </a>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                    <SidebarMenuItem>
                        <SidebarMenuButton as-child :tooltip="$t('nav.help')">
                            <a href="/handbuch">
                                <Book />
                                <span>{{ $t('nav.help') }}</span>
                            </a>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarGroup>
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>

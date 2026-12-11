<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Check, ChevronsUpDown, LayoutList } from '@lucide/vue';
import { computed } from 'vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { index, show } from '@/routes/workspaces';

const page = usePage();
const workspaces = computed(() => page.props.workspaces ?? []);
const current = computed(() => page.props.currentWorkspace);
const { isMobile } = useSidebar();

const initial = (name: string) => name.trim().charAt(0).toUpperCase();
</script>

<template>
    <SidebarMenu>
        <SidebarMenuItem>
            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <SidebarMenuButton
                        size="lg"
                        class="data-[state=open]:bg-sidebar-accent data-[state=open]:text-sidebar-accent-foreground"
                        :tooltip="$t('nav.switchWorkspace')"
                        data-test="workspace-switcher"
                    >
                        <div
                            class="flex aspect-square size-8 items-center justify-center rounded-md bg-sidebar-primary text-sm font-semibold text-sidebar-primary-foreground"
                            aria-hidden="true"
                        >
                            {{ current ? initial(current.name) : '–' }}
                        </div>
                        <div
                            class="grid flex-1 text-left text-sm leading-tight"
                        >
                            <span
                                class="truncate text-xs text-muted-foreground"
                            >
                                {{ $t('nav.workspace') }}
                            </span>
                            <span class="truncate font-medium">
                                {{ current?.name ?? $t('nav.noWorkspace') }}
                            </span>
                        </div>
                        <ChevronsUpDown class="ml-auto size-4" />
                    </SidebarMenuButton>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    class="w-(--reka-dropdown-menu-trigger-width) min-w-56 rounded-lg"
                    :side="isMobile ? 'bottom' : 'right'"
                    align="start"
                    :side-offset="4"
                >
                    <DropdownMenuLabel class="text-xs text-muted-foreground">
                        {{ $t('nav.switchWorkspace') }}
                    </DropdownMenuLabel>
                    <DropdownMenuItem
                        v-for="workspace in workspaces"
                        :key="workspace.id"
                        as-child
                    >
                        <Link
                            :href="show(workspace.slug)"
                            class="flex w-full items-center gap-2"
                        >
                            <span class="truncate">{{ workspace.name }}</span>
                            <Check
                                v-if="workspace.id === current?.id"
                                class="ml-auto size-4"
                            />
                        </Link>
                    </DropdownMenuItem>
                    <DropdownMenuSeparator v-if="workspaces.length > 0" />
                    <DropdownMenuItem as-child>
                        <Link
                            :href="index()"
                            class="flex w-full items-center gap-2"
                        >
                            <LayoutList class="size-4" />
                            {{ $t('nav.allWorkspaces') }}
                        </Link>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </SidebarMenuItem>
    </SidebarMenu>
</template>

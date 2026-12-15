<script setup lang="ts">
import { useEcho } from '@laravel/echo-vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { Badge } from '@/components/ui/badge';
import { Toaster } from '@/components/ui/sonner';
import type { BreadcrumbItem, GuestIdentity } from '@/types';

/**
 * Pages of an invite-link guest (D-071): no sidebar, because there is only the
 * one affair. The breadcrumbs lead from a vote back to it.
 */
const props = defineProps<{
    guest: GuestIdentity;
    breadcrumbs: BreadcrumbItem[];
}>();

// Banned, or the link was revoked: the reload shows that the access is over.
useEcho(`guest.${props.guest.id}`, '.access.ended', () =>
    window.location.reload(),
);
</script>

<template>
    <div class="flex min-h-svh flex-col bg-background">
        <header
            class="flex h-14 shrink-0 items-center justify-between gap-3 border-b px-4 md:px-6"
            data-test="guest-header"
        >
            <span class="flex items-center gap-2 font-medium">
                <AppLogoIcon class="size-6" />
                Votometer
            </span>
            <span class="flex min-w-0 items-center gap-2 text-sm">
                <span class="truncate">{{ guest.name }}</span>
                <Badge variant="secondary">{{
                    $t(guest.canEdit ? 'guests.badge' : 'guests.badgeViewer')
                }}</Badge>
            </span>
        </header>
        <nav
            v-if="breadcrumbs.length > 1"
            class="border-b px-4 py-2 md:px-6"
            data-test="guest-breadcrumbs"
        >
            <Breadcrumbs :breadcrumbs="breadcrumbs" />
        </nav>
        <main class="min-w-0 flex-1 overflow-x-clip">
            <slot />
        </main>
        <Toaster />
    </div>
</template>

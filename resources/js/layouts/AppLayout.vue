<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import AppLayout from '@/layouts/app/AppSidebarLayout.vue';
import GuestLayout from '@/layouts/GuestLayout.vue';
import type { BreadcrumbItem } from '@/types';

const { breadcrumbs = [] } = defineProps<{
    breadcrumbs?: BreadcrumbItem[];
}>();

const page = usePage();
</script>

<template>
    <GuestLayout
        v-if="page.props.guest"
        :key="page.props.guest.id"
        :guest="page.props.guest"
        :breadcrumbs="breadcrumbs"
    >
        <slot />
    </GuestLayout>
    <AppLayout v-else :breadcrumbs="breadcrumbs">
        <slot />
    </AppLayout>
</template>

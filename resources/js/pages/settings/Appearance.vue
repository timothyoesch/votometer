<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import Heading from '@/components/Heading.vue';
import { t } from '@/i18n';
import { edit } from '@/routes/appearance';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: t('settings.appearance.pageTitle'),
                href: edit(),
            },
        ],
    },
});
</script>

<template>
    <Head :title="$t('settings.appearance.pageTitle')" />

    <h1 class="sr-only">{{ $t('settings.appearance.pageTitle') }}</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            :title="$t('settings.appearance.pageTitle')"
            :description="$t('settings.appearance.description')"
        />
        <AppearanceTabs />
    </div>
</template>

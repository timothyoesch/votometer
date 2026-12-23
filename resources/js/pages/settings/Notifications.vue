<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import NotificationPreferencesForm from '@/components/notifications/NotificationPreferencesForm.vue';
import { t } from '@/i18n';
import { update } from '@/routes/notifications';
import type { WorkspacePreferences } from '@/types';

defineProps<{ workspaces: WorkspacePreferences[] }>();
</script>

<template>
    <Head :title="t('notifications.title')" />

    <div class="space-y-6">
        <Heading
            variant="small"
            :title="$t('notifications.title')"
            :description="$t('notifications.description')"
        />
        <NotificationPreferencesForm
            :workspaces="workspaces"
            :url="update().url"
            method="put"
        />
    </div>
</template>

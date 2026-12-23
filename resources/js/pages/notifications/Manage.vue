<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import NotificationPreferencesForm from '@/components/notifications/NotificationPreferencesForm.vue';
import { t } from '@/i18n';
import type { WorkspacePreferences } from '@/types';

/** The preferences behind the signed link in every e-mail (D-107). */
defineProps<{
    name: string;
    workspaces: WorkspacePreferences[];
    updateUrl: string;
}>();
</script>

<template>
    <Head :title="t('notifications.title')" />

    <main class="mx-auto flex w-full max-w-2xl flex-col gap-6 p-4 md:p-8">
        <AppLogoIcon class="size-8 fill-current" />
        <div>
            <h1 class="text-xl font-semibold">
                {{ $t('notifications.title') }}
            </h1>
            <p class="text-sm text-muted-foreground">
                {{ $t('notifications.manageFor', { name }) }}
            </p>
        </div>
        <NotificationPreferencesForm
            :workspaces="workspaces"
            :url="updateUrl"
            method="post"
        />
    </main>
</template>

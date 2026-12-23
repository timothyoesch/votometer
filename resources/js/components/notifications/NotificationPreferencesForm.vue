<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import type { NotificationPreferences, WorkspacePreferences } from '@/types';

/**
 * Preferences per workspace (D-107), saved on every change. Used in the
 * settings and on the signed page from the e-mails.
 */
const props = defineProps<{
    workspaces: WorkspacePreferences[];
    /** Where to send one workspace's preferences. */
    url: string;
    method: 'put' | 'post';
}>();

const state = reactive(
    Object.fromEntries(
        props.workspaces.map((w) => [w.id, { ...w.preferences }]),
    ) as Record<string, NotificationPreferences>,
);

const IMMEDIATE = ['mentions', 'replies'] as const;
const DIGEST = [
    'digest_tasks',
    'digest_changes',
    'digest_people',
    'digest_followed',
] as const;

const save = (workspaceId: string) =>
    router[props.method](
        props.url,
        { workspace_id: workspaceId, ...state[workspaceId] },
        { preserveScroll: true, preserveState: true },
    );
</script>

<template>
    <p v-if="workspaces.length === 0" class="text-sm text-muted-foreground">
        {{ $t('notifications.noWorkspaces') }}
    </p>
    <section
        v-for="workspace in workspaces"
        :key="workspace.id"
        class="space-y-4 rounded-lg border p-4"
        :data-test="`preferences-${workspace.id}`"
    >
        <h3 class="font-medium">{{ workspace.name }}</h3>
        <fieldset class="grid gap-2">
            <legend class="mb-1 text-sm font-medium">
                {{ $t('notifications.immediately') }}
            </legend>
            <label
                v-for="field in IMMEDIATE"
                :key="field"
                class="flex items-center gap-2 text-sm"
            >
                <input
                    v-model="state[workspace.id][field]"
                    type="checkbox"
                    :data-test="`${field}-${workspace.id}`"
                    @change="save(workspace.id)"
                />
                {{ $t(`notifications.fields.${field}`) }}
            </label>
            <p class="text-xs text-muted-foreground">
                {{ $t('notifications.immediatelyHelp') }}
            </p>
        </fieldset>
        <fieldset class="grid gap-2">
            <legend class="mb-1 text-sm font-medium">
                {{ $t('notifications.digest') }}
            </legend>
            <label
                v-for="field in DIGEST"
                :key="field"
                class="flex items-center gap-2 text-sm"
            >
                <input
                    v-model="state[workspace.id][field]"
                    type="checkbox"
                    :data-test="`${field}-${workspace.id}`"
                    @change="save(workspace.id)"
                />
                {{ $t(`notifications.fields.${field}`) }}
            </label>
            <p class="text-xs text-muted-foreground">
                {{ $t('notifications.digestHelp') }}
            </p>
        </fieldset>
    </section>
</template>

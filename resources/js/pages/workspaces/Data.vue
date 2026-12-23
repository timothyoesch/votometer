<script setup lang="ts">
import {
    Head,
    router,
    setLayoutProps,
    useForm,
    usePage,
} from '@inertiajs/vue3';
import { Download, TriangleAlert } from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDateTime } from '@/composables/useFormat';
import { t } from '@/i18n';
import { edit } from '@/routes/workspaces';
import { destroy, show } from '@/routes/workspaces/data';
import { store as storeExport } from '@/routes/workspaces/exports';

type Export = {
    id: string;
    status: 'pending' | 'ready' | 'failed' | 'expired';
    requestedBy: string | null;
    createdAt: string | null;
    expiresAt: string | null;
    size: number | null;
};

/**
 * «Daten» (D-111): export the workspace, or delete it. Owners only.
 */
defineProps<{ exports: Export[]; deletionDays: number }>();

const page = usePage();
const workspace = computed(() => page.props.currentWorkspace);
const slug = computed(() => workspace.value?.slug ?? '');
setLayoutProps({
    breadcrumbs: [
        { title: t('nav.workspaceSettings'), href: edit(slug.value) },
        { title: t('data.title'), href: show(slug.value) },
    ],
});

const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string>,
);
const startExport = () =>
    router.post(storeExport(slug.value).url, {}, { preserveScroll: true });
const megabytes = (size: number | null) =>
    size === null ? '' : `${(size / 1024 / 1024).toFixed(1)} MB`;

const form = useForm({ name: '', code: '' });
const canDelete = computed(
    () => form.name === workspace.value?.name && form.code.trim() !== '',
);
const remove = () =>
    form.delete(destroy(slug.value).url, { preserveScroll: true });
</script>

<template>
    <Head :title="t('data.title')" />

    <div class="mx-auto flex w-full max-w-2xl flex-col gap-8 p-4 md:p-6">
        <Heading
            :title="$t('data.title')"
            :description="$t('data.description')"
        />

        <section class="space-y-3" data-test="export">
            <h2 class="text-lg font-medium">{{ $t('data.export.title') }}</h2>
            <p class="text-sm text-muted-foreground">
                {{ $t('data.export.help') }}
            </p>
            <p
                class="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200"
                data-test="export-committee"
            >
                {{ $t('data.export.committee') }}
            </p>
            <Button data-test="start-export" @click="startExport">{{
                $t('data.export.start')
            }}</Button>
            <InputError :message="errors.export" />
            <ul
                v-if="exports.length"
                class="divide-y rounded-lg border text-sm"
            >
                <li
                    v-for="item in exports"
                    :key="item.id"
                    class="flex flex-wrap items-center gap-2 p-3"
                    data-test="export-item"
                >
                    <span class="flex-1">
                        {{
                            item.createdAt
                                ? formatDateTime(item.createdAt)
                                : '–'
                        }}
                        <span class="text-muted-foreground"
                            >· {{ item.requestedBy ?? '–' }}</span
                        >
                    </span>
                    <span class="text-muted-foreground">
                        {{ $t(`data.export.status.${item.status}`) }}
                        <template v-if="item.status === 'ready'">
                            · {{ megabytes(item.size) }} ·
                            {{
                                $t('data.export.until', {
                                    date: formatDateTime(item.expiresAt ?? ''),
                                })
                            }}
                        </template>
                    </span>
                    <Download
                        v-if="item.status === 'ready'"
                        class="size-4 text-muted-foreground"
                        :title="$t('data.export.mailed')"
                    />
                </li>
            </ul>
        </section>

        <section
            class="space-y-3 rounded-lg border border-rose-300 p-4 dark:border-rose-900"
            data-test="delete-workspace"
        >
            <h2
                class="flex items-center gap-2 text-lg font-medium text-rose-700 dark:text-rose-400"
            >
                <TriangleAlert class="size-5" />{{ $t('data.delete.title') }}
            </h2>
            <p class="text-sm">
                {{ $t('data.delete.help', { days: deletionDays }) }}
            </p>
            <form class="grid gap-3" @submit.prevent="remove">
                <div class="grid gap-1">
                    <Label for="delete-name">{{
                        $t('data.delete.name', { name: workspace?.name ?? '' })
                    }}</Label>
                    <Input
                        id="delete-name"
                        v-model="form.name"
                        autocomplete="off"
                    />
                    <InputError :message="form.errors.name" />
                </div>
                <div class="grid gap-1">
                    <Label for="delete-code">{{
                        $t('data.delete.code')
                    }}</Label>
                    <Input
                        id="delete-code"
                        v-model="form.code"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                        class="w-48"
                    />
                    <InputError :message="form.errors.code" />
                </div>
                <Button
                    type="submit"
                    variant="destructive"
                    class="justify-self-start"
                    :disabled="!canDelete || form.processing"
                    data-test="confirm-delete"
                >
                    {{ $t('data.delete.submit') }}
                </Button>
            </form>
        </section>
    </div>
</template>

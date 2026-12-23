<script setup lang="ts">
import { Head, Link, setLayoutProps, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import TaskList from '@/components/tasks/TaskList.vue';
import { t } from '@/i18n';
import { index } from '@/routes/workspaces/tasks';
import type { Mentionable, TaskItem } from '@/types';

/** «Aufgaben» (D-108): mine or all, open or done; overdue first. */
const props = defineProps<{
    tasks: TaskItem[];
    filter: { scope: 'mine' | 'all'; state: 'open' | 'done' };
    assignees: { value: string; label: string }[];
    canCreate: boolean;
}>();

const page = usePage();
const slug = computed(() => page.props.currentWorkspace?.slug ?? '');
setLayoutProps({
    breadcrumbs: [{ title: t('nav.tasks'), href: index(slug.value) }],
});

const people = computed<Mentionable[]>(() =>
    props.assignees.map((a) => ({ id: Number(a.value), name: a.label })),
);
const url = (change: Partial<typeof props.filter>) =>
    index(slug.value, { query: { ...props.filter, ...change } });
</script>

<template>
    <Head :title="t('nav.tasks')" />

    <div class="mx-auto flex w-full max-w-4xl flex-col gap-4 p-4 md:p-6">
        <Heading :title="$t('nav.tasks')" :description="$t('tasks.pageHelp')" />

        <nav class="flex flex-wrap gap-4 text-sm" data-test="task-filters">
            <div class="flex gap-1 rounded-md border p-1">
                <Link
                    v-for="scope in ['mine', 'all'] as const"
                    :key="scope"
                    :href="url({ scope })"
                    class="rounded px-2 py-1"
                    :class="
                        filter.scope === scope ? 'bg-muted font-medium' : ''
                    "
                    :aria-current="filter.scope === scope ? 'page' : undefined"
                    >{{ $t(`tasks.filters.${scope}`) }}</Link
                >
            </div>
            <div class="flex gap-1 rounded-md border p-1">
                <Link
                    v-for="state in ['open', 'done'] as const"
                    :key="state"
                    :href="url({ state })"
                    class="rounded px-2 py-1"
                    :class="
                        filter.state === state ? 'bg-muted font-medium' : ''
                    "
                    :aria-current="filter.state === state ? 'page' : undefined"
                    >{{ $t(`tasks.filters.${state}`) }}</Link
                >
            </div>
        </nav>

        <TaskList
            :workspace="slug"
            :tasks="tasks"
            :assignees="people"
            :can-create="canCreate"
            :empty-text="$t(`tasks.emptyFor.${filter.scope}_${filter.state}`)"
        />
    </div>
</template>

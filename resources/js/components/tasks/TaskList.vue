<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import TaskDialog from '@/components/tasks/TaskDialog.vue';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/composables/useFormat';
import { show as showAffair } from '@/routes/workspaces/affairs';
import { show as showVote } from '@/routes/workspaces/affairs/votes';
import { show as showPerson } from '@/routes/workspaces/people';
import { destroy, update } from '@/routes/workspaces/tasks';
import type { Mentionable, TaskContext, TaskItem } from '@/types';

/**
 * Tasks (D-108): open ones first, overdue at the top; tick off, change,
 * delete, and add one linked to where the list is shown.
 */
const props = withDefaults(
    defineProps<{
        workspace: string;
        tasks: TaskItem[];
        assignees: Mentionable[];
        canCreate: boolean;
        context?: TaskContext;
        reloadOnly?: string[];
        /** Hide the links that are obvious here, e.g. the Geschäft on its page. */
        hide?: ('affair' | 'vote' | 'person')[];
        emptyText?: string;
    }>(),
    {
        context: () => ({}),
        reloadOnly: undefined,
        hide: () => [],
        emptyText: undefined,
    },
);

const dialogOpen = ref(false);
const editing = ref<TaskItem | null>(null);
const deleting = ref<TaskItem | null>(null);
const open = computed(() => props.tasks.filter((t) => !t.done));
const done = computed(() => props.tasks.filter((t) => t.done));

const create = () => {
    editing.value = null;
    dialogOpen.value = true;
};
const edit = (task: TaskItem) => {
    editing.value = task;
    dialogOpen.value = true;
};
const toggle = (task: TaskItem) =>
    router.patch(
        update({ workspace: props.workspace, task: task.id }).url,
        { done: !task.done },
        { preserveScroll: true, only: props.reloadOnly },
    );
const remove = () => {
    if (!deleting.value) return;
    router.delete(
        destroy({ workspace: props.workspace, task: deleting.value.id }).url,
        { preserveScroll: true, only: props.reloadOnly },
    );
    deleting.value = null;
};
</script>

<template>
    <div class="space-y-3" data-test="task-list">
        <div v-if="canCreate" class="flex justify-end">
            <Button
                variant="outline"
                size="sm"
                data-test="task-new"
                @click="create"
            >
                <Plus class="size-4" />{{ $t('tasks.new') }}
            </Button>
        </div>
        <p v-if="tasks.length === 0" class="text-sm text-muted-foreground">
            {{ emptyText ?? $t('tasks.empty') }}
        </p>
        <ul v-if="open.length" class="divide-y rounded-lg border text-sm">
            <li
                v-for="task in open"
                :key="task.id"
                class="flex items-start gap-3 p-3"
                data-test="task"
            >
                <input
                    type="checkbox"
                    class="mt-1"
                    :checked="false"
                    :disabled="!task.can.complete"
                    :aria-label="$t('tasks.complete')"
                    data-test="task-toggle"
                    @change="toggle(task)"
                />
                <div class="min-w-0 flex-1 space-y-0.5">
                    <p class="font-medium">{{ task.title }}</p>
                    <p
                        v-if="task.body"
                        class="whitespace-pre-line text-muted-foreground"
                    >
                        {{ task.body }}
                    </p>
                    <p
                        class="flex flex-wrap gap-x-2 text-xs text-muted-foreground"
                    >
                        <span
                            v-if="task.dueOn"
                            :class="{
                                'font-medium text-rose-700 dark:text-rose-400':
                                    task.overdue,
                            }"
                            data-test="task-due"
                            >{{
                                task.overdue
                                    ? $t('tasks.overdueSince', {
                                          date: formatDate(task.dueOn),
                                      })
                                    : $t('tasks.dueBy', {
                                          date: formatDate(task.dueOn),
                                      })
                            }}</span
                        >
                        <span>{{
                            task.assignee?.name ?? $t('tasks.nobody')
                        }}</span>
                        <Link
                            v-if="task.affair && !hide.includes('affair')"
                            :href="
                                showAffair({
                                    workspace,
                                    affair: task.affair.id,
                                })
                            "
                            class="hover:underline"
                            >{{
                                task.affair.shortNumber ?? task.affair.title
                            }}</Link
                        >
                        <Link
                            v-if="
                                task.vote &&
                                task.affair &&
                                !hide.includes('vote')
                            "
                            :href="
                                showVote({
                                    workspace,
                                    affair: task.affair.id,
                                    vote: task.vote.id,
                                })
                            "
                            class="hover:underline"
                            >{{ task.vote.council }} –
                            {{ task.vote.title }}</Link
                        >
                        <Link
                            v-if="task.person && !hide.includes('person')"
                            :href="
                                showPerson({
                                    workspace,
                                    person: task.person.id,
                                })
                            "
                            class="hover:underline"
                            >{{ task.person.name }}</Link
                        >
                    </p>
                </div>
                <Button
                    v-if="task.can.update"
                    variant="ghost"
                    size="icon"
                    :aria-label="$t('common.edit')"
                    @click="edit(task)"
                    ><Pencil class="size-4"
                /></Button>
                <Button
                    v-if="task.can.delete"
                    variant="ghost"
                    size="icon"
                    :aria-label="$t('tasks.delete')"
                    @click="deleting = task"
                    ><Trash2 class="size-4"
                /></Button>
            </li>
        </ul>
        <details v-if="done.length" class="text-sm">
            <summary class="cursor-pointer text-muted-foreground">
                {{ $t('tasks.doneCount', { count: done.length }, done.length) }}
            </summary>
            <ul class="mt-2 divide-y rounded-lg border">
                <li
                    v-for="task in done"
                    :key="task.id"
                    class="flex items-center gap-3 p-3 text-muted-foreground"
                    data-test="task-done"
                >
                    <input
                        type="checkbox"
                        checked
                        :disabled="!task.can.complete"
                        :aria-label="$t('tasks.reopen')"
                        @change="toggle(task)"
                    />
                    <span class="flex-1 line-through">{{ task.title }}</span>
                </li>
            </ul>
        </details>

        <TaskDialog
            v-model:open="dialogOpen"
            :workspace="workspace"
            :assignees="assignees"
            :task="editing"
            :context="context"
            :reload-only="reloadOnly"
        />
        <ConfirmDialog
            :open="deleting !== null"
            :title="$t('tasks.deleteTitle')"
            :description="deleting?.title"
            :confirm-label="$t('tasks.delete')"
            @update:open="(v) => !v && (deleting = null)"
            @confirm="remove"
        />
    </div>
</template>

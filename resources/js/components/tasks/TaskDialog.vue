<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { X } from '@lucide/vue';
import { computed, reactive, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import TextArea from '@/components/TextArea.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/i18n';
import { options as affairOptions } from '@/routes/workspaces/affairs';
import { store, update } from '@/routes/workspaces/tasks';
import type { Mentionable, TaskContext, TaskItem } from '@/types';

/**
 * Create or change a task (D-108). Links come from where it is created and
 * can be removed; on «Aufgaben» a Geschäft can be chosen.
 */
const props = defineProps<{
    workspace: string;
    assignees: Mentionable[];
    /** Editing this task; otherwise a new one. */
    task?: TaskItem | null;
    context?: TaskContext;
    reloadOnly?: string[];
}>();
const open = defineModel<boolean>('open', { default: false });

const page = usePage();
const me = computed(() => page.props.auth?.user?.id ?? null);

const blank = () => ({
    title: props.task?.title ?? '',
    body: props.task?.body ?? '',
    assignee: String(props.task?.assignee?.id ?? me.value ?? ''),
    dueOn: props.task?.dueOn ?? '',
    affair: props.task?.affair
        ? {
              id: props.task.affair.id,
              label: `${props.task.affair.shortNumber ?? ''} ${props.task.affair.title}`.trim(),
          }
        : (props.context?.affair ?? null),
    vote: props.task?.vote
        ? {
              id: props.task.vote.id,
              label: `${props.task.vote.council} – ${props.task.vote.title}`,
          }
        : (props.context?.vote ?? null),
    person: props.task?.person
        ? { id: props.task.person.id, label: props.task.person.name }
        : (props.context?.person ?? null),
    chosenAffair: '',
    processing: false,
    errors: {} as Record<string, string>,
});
const form = reactive(blank());
watch(open, (isOpen) => {
    if (isOpen) Object.assign(form, blank());
});

const assigneeOptions = computed(() =>
    Object.fromEntries([
        ['', t('tasks.nobody')],
        ...props.assignees.map((a) => [String(a.id), a.name]),
    ]),
);
const searchAffairs = (query: string) =>
    affairOptions.url(props.workspace, { query: { q: query } });

const submit = () => {
    const data = {
        title: form.title,
        body: form.body || null,
        assignee_id: form.assignee === '' ? null : Number(form.assignee),
        due_on: form.dueOn || null,
        affair_id: form.affair?.id ?? (form.chosenAffair || null),
        vote_id: form.vote?.id ?? null,
        person_id: form.person?.id ?? null,
    };
    const options = {
        preserveScroll: true,
        only: props.reloadOnly,
        onStart: () => ((form.processing = true), (form.errors = {})),
        onFinish: () => (form.processing = false),
        onError: (errors: Record<string, string>) => (form.errors = errors),
        onSuccess: () => (open.value = false),
    };

    if (props.task)
        router.patch(
            update({ workspace: props.workspace, task: props.task.id }).url,
            data,
            options,
        );
    else router.post(store(props.workspace).url, data, options);
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>{{
                    task ? $t('tasks.edit') : $t('tasks.new')
                }}</DialogTitle>
            </DialogHeader>
            <form
                id="task-form"
                class="grid gap-4"
                data-test="task-form"
                @submit.prevent="submit"
            >
                <div class="grid gap-1">
                    <Label for="task-title">{{ $t('tasks.title') }}</Label>
                    <Input
                        id="task-title"
                        v-model="form.title"
                        required
                        maxlength="255"
                        :placeholder="$t('tasks.titlePlaceholder')"
                    />
                    <InputError :message="form.errors.title" />
                </div>
                <div class="grid gap-1">
                    <Label for="task-body">{{ $t('tasks.body') }}</Label>
                    <TextArea
                        id="task-body"
                        v-model="form.body"
                        rows="3"
                        maxlength="5000"
                    />
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-1">
                        <Label for="task-assignee">{{
                            $t('tasks.assignee')
                        }}</Label>
                        <NativeSelect
                            id="task-assignee"
                            v-model="form.assignee"
                            :options="assigneeOptions"
                        />
                        <InputError :message="form.errors.assignee_id" />
                    </div>
                    <div class="grid gap-1">
                        <Label for="task-due">{{ $t('tasks.dueOn') }}</Label>
                        <Input id="task-due" v-model="form.dueOn" type="date" />
                    </div>
                </div>
                <div class="grid gap-1">
                    <span class="text-sm font-medium">{{
                        $t('tasks.links')
                    }}</span>
                    <div class="flex flex-wrap gap-2" data-test="task-links">
                        <template
                            v-for="key in ['affair', 'vote', 'person'] as const"
                            :key="key"
                        >
                            <span
                                v-if="form[key]"
                                class="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-xs"
                            >
                                {{ $t(`tasks.link.${key}`) }}:
                                {{ form[key]!.label }}
                                <button
                                    type="button"
                                    class="text-muted-foreground hover:text-foreground"
                                    :aria-label="$t('tasks.removeLink')"
                                    @click="
                                        form[key] = null;
                                        if (key === 'affair') form.vote = null;
                                    "
                                >
                                    <X class="size-3" />
                                </button>
                            </span>
                        </template>
                    </div>
                    <SearchableSelect
                        v-if="!form.affair && !form.vote"
                        id="task-affair"
                        v-model="form.chosenAffair"
                        :options="[{ value: '', label: $t('tasks.noAffair') }]"
                        :search-url="searchAffairs"
                        data-test="task-affair"
                    />
                    <InputError
                        :message="
                            form.errors.affair_id ??
                            form.errors.vote_id ??
                            form.errors.person_id
                        "
                    />
                </div>
            </form>
            <DialogFooter>
                <Button
                    type="submit"
                    form="task-form"
                    :disabled="form.processing"
                    data-test="task-save"
                    >{{ $t('tasks.save') }}</Button
                >
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>

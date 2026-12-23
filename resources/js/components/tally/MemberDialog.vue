<script setup lang="ts">
import TaskList from '@/components/tasks/TaskList.vue';
import { useCommentContext } from '@/composables/useCommentContext';
import { router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import CommentSection from '@/components/comments/CommentSection.vue';
import CommentThread from '@/components/comments/CommentThread.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import TextArea from '@/components/TextArea.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { STANCE_KEYS, stanceStyle } from '@/composables/useStanceStyle';
import { formatDateTime } from '@/composables/useFormat';
import InterestSummary from '@/components/people/InterestSummary.vue';
import { getJson } from '@/lib/http';
import type { OurPosition, Stance } from '@/lib/tally';
import type {
    AssessmentPatch,
    AssessmentState,
    CommentItem,
    OfficialDecision,
    HistoryEvent,
    Member,
    Mentionable,
    TallyOptions,
    TaskContext,
    TaskItem,
} from '@/types';

// On a Kommissions-Entscheid, general notes are only read (D-103): they
// show everywhere, so nothing written here may go into them.
const commentContext = useCommentContext();

const props = defineProps<{
    member: Member | null;
    assessment: AssessmentState | null;
    options: TallyOptions;
    ourPosition: OurPosition;
    canAssess: boolean;
    historyUrl: string;
    /** Phase 8: comments, owners and hints for this member in this affair. */
    context: {
        workspace: string;
        affairId: string;
        vote: { id: string; label: string };
        comments: CommentItem[];
        /** General notes about members, without an affair (D-058). */
        personNotes: CommentItem[];
        mentionable: Mentionable[];
        canComment: boolean;
        owners: number[];
        workspaceMembers: Mentionable[];
        canAssignOwners: boolean;
        /** null for guests: these lead outside their affair. */
        ownersUrl: string | null;
        hintsUrl: string | null;
        /** Interessenbindungen, also for guests (D-100). */
        interestsUrl: string | null;
        personUrl: string | null;
        /** Tasks about this member here (D-108); none for guests. */
        tasks?: TaskItem[];
        canCreateTasks?: boolean;
        taskContext?: TaskContext;
    };
}>();
const emit = defineEmits<{ save: [patch: AssessmentPatch]; close: [] }>();

const stance = ref<Stance>('unknown');
const confidence = ref('');
const source = ref('');
const note = ref('');

watch(
    () => [props.member, props.assessment] as const,
    () => {
        stance.value = props.assessment?.stance ?? 'unknown';
        confidence.value = props.assessment?.confidence ?? '';
        source.value = props.assessment?.source ?? '';
        note.value = props.assessment?.note ?? '';
    },
    { immediate: true },
);

// History of this member in the scenario (Phase 7), loaded on demand.
const history = ref<HistoryEvent[] | null>(null);
const showHistory = async () => {
    if (!props.member) return;
    history.value = (
        await getJson<{ events: HistoryEvent[] }>(
            `${props.historyUrl}?person=${props.member.id}`,
        )
    ).events;
};
watch(
    () => props.member?.id,
    () => (history.value = null),
);

// --- Pat*in ---------------------------------------------------------
const owners = ref<number[]>([]);
watch(
    () => [props.member?.id, props.context.owners] as const,
    () => (owners.value = [...props.context.owners]),
    { immediate: true },
);
const saveOwners = () => {
    if (!props.member || !props.context.ownersUrl) return;
    router.put(
        props.context.ownersUrl,
        { person_id: props.member.id, user_ids: owners.value },
        { preserveScroll: true, only: ['owners'] },
    );
};

// --- Hints from affairs sharing a label or topic (PLAN.md §7.1) -------------
type Hint = {
    affair: { title: string; shortNumber: string | null };
    vote: { title: string; council: string };
    stance: Stance;
    forUs: boolean | null;
    shared: string[];
    decision: OfficialDecision | null;
};
const hints = ref<Hint[] | null>(null);
watch(
    () => props.member?.id,
    async (id) => {
        hints.value = null;
        if (!id || !props.context.hintsUrl) return;
        try {
            hints.value = (
                await getJson<{ hints: Hint[] }>(
                    `${props.context.hintsUrl}?person=${id}`,
                )
            ).hints;
        } catch {
            hints.value = [];
        }
    },
    { immediate: true },
);

const memberNotes = computed(() =>
    props.context.personNotes.filter(
        (c) => c.subject.id === String(props.member?.id),
    ),
);

const memberComments = computed(() =>
    props.context.comments.filter(
        (c) =>
            c.subject.type === 'person' &&
            c.subject.id === String(props.member?.id),
    ),
);

const save = () => {
    if (!props.member) return;
    emit('save', {
        person_id: props.member.id,
        stance: stance.value,
        confidence: confidence.value || null,
        source: source.value || null,
        note: note.value.trim() || null,
    });
};
</script>

<template>
    <Dialog
        :open="member !== null"
        @update:open="(open) => !open && emit('close')"
    >
        <DialogContent
            v-if="member"
            class="max-h-[90vh] overflow-y-auto sm:max-w-2xl"
        >
            <DialogHeader>
                <DialogTitle class="flex items-center gap-3">
                    <img
                        v-if="member.portrait"
                        :src="member.portrait"
                        alt=""
                        class="size-12 rounded-full object-cover"
                    />
                    <span>
                        <a
                            v-if="context.personUrl"
                            :href="context.personUrl"
                            class="hover:underline"
                        >
                            {{ member.name }}
                        </a>
                        <template v-else>{{ member.name }}</template>
                        <span
                            class="block text-sm font-normal text-muted-foreground"
                        >
                            {{
                                [
                                    member.parlGroup?.abbreviation,
                                    member.party,
                                    member.canton,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')
                            }}
                        </span>
                    </span>
                </DialogTitle>
                <DialogDescription
                    v-if="member.portrait && member.portraitSource"
                    class="text-xs"
                >
                    <a
                        :href="member.portraitSource"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="hover:underline"
                        >{{ $t('tally.portraitCredit') }}</a
                    >
                </DialogDescription>
                <a
                    v-if="context.personUrl"
                    :href="context.personUrl"
                    class="text-sm underline-offset-4 hover:underline"
                    data-test="person-link"
                    >{{ $t('people.open') }}</a
                >
            </DialogHeader>

            <form class="space-y-4" @submit.prevent="save">
                <fieldset class="grid gap-2" :disabled="!canAssess">
                    <legend class="mb-1 text-sm font-medium">
                        {{ $t('tally.dialog.stance') }}
                    </legend>
                    <div class="flex flex-wrap gap-2">
                        <label
                            v-for="(key, i) in STANCE_KEYS"
                            :key="key"
                            class="cursor-pointer"
                        >
                            <input
                                v-model="stance"
                                type="radio"
                                :value="key"
                                class="peer sr-only"
                            />
                            <span
                                class="inline-flex rounded-full px-3 py-1 text-sm ring-offset-2 peer-checked:ring-2 peer-checked:ring-ring peer-focus-visible:ring-2"
                                :class="stanceStyle(key, ourPosition).chip"
                            >
                                <span class="mr-1 text-xs opacity-60">{{
                                    i + 1
                                }}</span
                                >{{ options.stances[key] }}
                            </span>
                        </label>
                    </div>
                </fieldset>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-1">
                        <Label for="confidence">{{
                            $t('tally.dialog.confidence')
                        }}</Label>
                        <NativeSelect
                            id="confidence"
                            v-model="confidence"
                            :options="{ '': '–', ...options.confidence }"
                            :disabled="!canAssess"
                        />
                    </div>
                    <div class="grid gap-1">
                        <Label for="source">{{
                            $t('tally.dialog.source')
                        }}</Label>
                        <NativeSelect
                            id="source"
                            v-model="source"
                            :options="{ '': '–', ...options.sources }"
                            :disabled="!canAssess"
                        />
                    </div>
                </div>

                <div class="grid gap-1">
                    <Label for="note">{{ $t('tally.dialog.note') }}</Label>
                    <TextArea
                        id="note"
                        v-model="note"
                        rows="3"
                        maxlength="2000"
                        :disabled="!canAssess"
                    />
                </div>

                <p class="text-xs text-muted-foreground">
                    <template v-if="assessment?.updated_at">{{
                        $t('tally.dialog.updatedAt', {
                            date: formatDateTime(assessment.updated_at),
                        })
                    }}</template>
                    <button
                        v-if="history === null"
                        type="button"
                        class="ml-2 underline"
                        data-test="show-history"
                        @click="showHistory"
                    >
                        {{ $t('tally.dialog.history') }}
                    </button>
                </p>
                <ol
                    v-if="history"
                    class="max-h-40 space-y-1 overflow-y-auto text-xs text-muted-foreground"
                    data-test="history"
                >
                    <li v-if="history.length === 0">
                        {{ $t('tally.dialog.noHistory') }}
                    </li>
                    <li v-for="event in history" :key="event.id">
                        {{ formatDateTime(event.at) }} · {{ event.by ?? '?' }}:
                        {{ options.stances[event.old] }} →
                        {{ options.stances[event.new] }}
                        <template v-if="event.undo"
                            >({{ $t('tally.undo') }})</template
                        >
                        <template v-if="event.note">
                            · «{{ event.note }}»</template
                        >
                    </li>
                </ol>

                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="secondary"
                        @click="emit('close')"
                        >{{ $t('common.close') }}</Button
                    >
                    <Button
                        v-if="canAssess"
                        type="submit"
                        data-test="save-assessment"
                        >{{ $t('common.save') }}</Button
                    >
                </DialogFooter>
            </form>

            <div class="space-y-5 border-t pt-4">
                <section class="space-y-2">
                    <h3 class="text-sm font-medium">
                        {{ $t('people.ownersHere') }}
                    </h3>
                    <div
                        v-if="context.canAssignOwners"
                        class="flex flex-wrap gap-3 text-sm"
                    >
                        <label
                            v-for="user in context.workspaceMembers"
                            :key="user.id"
                            class="flex items-center gap-1.5"
                        >
                            <input
                                v-model="owners"
                                type="checkbox"
                                :value="user.id"
                                class="size-4"
                                @change="saveOwners"
                            />
                            {{ user.name }}
                        </label>
                    </div>
                    <p v-else class="text-sm text-muted-foreground">
                        {{
                            context.workspaceMembers
                                .filter((u) => owners.includes(u.id))
                                .map((u) => u.name)
                                .join(', ') || $t('people.noOwners')
                        }}
                    </p>
                </section>

                <InterestSummary
                    v-if="context.interestsUrl"
                    :url="context.interestsUrl"
                    :person-id="member.id"
                    :person-url="context.personUrl"
                />

                <details
                    v-if="context.hintsUrl"
                    class="group space-y-2"
                    data-test="hints-section"
                >
                    <summary
                        class="cursor-pointer text-sm font-medium marker:text-muted-foreground"
                    >
                        {{ $t('people.hints') }}
                        <span class="text-muted-foreground tabular-nums"
                            >({{ hints === null ? '…' : hints.length }})</span
                        >
                    </summary>
                    <p
                        v-if="hints === null"
                        class="text-xs text-muted-foreground"
                    >
                        …
                    </p>
                    <p
                        v-else-if="hints.length === 0"
                        class="text-xs text-muted-foreground"
                    >
                        {{ $t('people.noHints') }}
                    </p>
                    <ul v-else class="space-y-1 text-xs" data-test="hints">
                        <li v-for="(hint, i) in hints" :key="i">
                            <span
                                :class="
                                    hint.forUs === true
                                        ? 'text-emerald-700 dark:text-emerald-400'
                                        : hint.forUs === false
                                          ? 'text-rose-700 dark:text-rose-400'
                                          : ''
                                "
                            >
                                {{ options.stances[hint.stance]
                                }}<template v-if="hint.forUs !== null">
                                    ({{
                                        hint.forUs
                                            ? $t('people.forUs')
                                            : $t('people.againstUs')
                                    }})</template
                                >
                            </span>
                            · {{ hint.affair.shortNumber ?? '' }}
                            {{ hint.affair.title }}, {{ hint.vote.council }} –
                            {{ hint.vote.title }}
                            <strong v-if="hint.decision" class="font-medium"
                                >· {{ $t('results.voted') }}:
                                {{
                                    $t(`results.decisions.${hint.decision}`)
                                }}</strong
                            >
                            <span class="text-muted-foreground"
                                >({{ hint.shared.join(', ') }})</span
                            >
                        </li>
                    </ul>
                </details>

                <details
                    v-if="memberNotes.length"
                    class="space-y-2"
                    data-test="general-notes"
                >
                    <summary
                        class="cursor-pointer text-sm font-medium marker:text-muted-foreground"
                    >
                        {{ $t('people.generalNotes') }}
                        <span class="text-muted-foreground tabular-nums"
                            >({{ memberNotes.length }})</span
                        >
                    </summary>
                    <CommentThread
                        :comments="memberNotes"
                        :workspace="context.workspace"
                        :mentionable="context.mentionable"
                        :can-comment="
                            context.canComment && !commentContext?.committee
                        "
                        :reload-only="['personNotes']"
                    />
                    <p
                        v-if="commentContext?.committee"
                        class="text-xs text-muted-foreground"
                        data-test="general-notes-read-only"
                    >
                        {{ $t('comments.generalNotesReadOnly') }}
                    </p>
                </details>

                <CommentSection
                    :key="member.id"
                    compact
                    :title="$t('people.commentsHere')"
                    :add-label="$t('comments.addNote')"
                    :comments="memberComments"
                    :workspace="context.workspace"
                    :affair-id="context.affairId"
                    :subject="{ type: 'person', id: String(member.id) }"
                    :mentionable="context.mentionable"
                    :can-comment="context.canComment"
                    allow-contact-log
                    :channels="options.channels"
                    :resulting-vote="canAssess ? context.vote : null"
                    :stances="options.stances"
                    :reload-only="['comments', 'assessments']"
                />

                <section
                    v-if="context.canCreateTasks || context.tasks?.length"
                    class="space-y-2"
                    data-test="member-tasks"
                >
                    <h3 class="text-sm font-medium">{{ $t('tasks.tab') }}</h3>
                    <TaskList
                        :key="`tasks-${member.id}`"
                        :workspace="context.workspace"
                        :tasks="context.tasks ?? []"
                        :assignees="context.workspaceMembers"
                        :can-create="context.canCreateTasks ?? false"
                        :context="{
                            ...context.taskContext,
                            person: { id: member.id, label: member.name },
                        }"
                        :hide="['affair', 'vote', 'person']"
                        :reload-only="['tasks']"
                    />
                </section>
            </div>
        </DialogContent>
    </Dialog>
</template>

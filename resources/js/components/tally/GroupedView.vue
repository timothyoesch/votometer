<script setup lang="ts">
import { ref } from 'vue';
import MemberChip from '@/components/tally/MemberChip.vue';
import { useMemberPointer } from '@/composables/useMemberPointer';
import { stanceStyle } from '@/composables/useStanceStyle';
import type { OurPosition, Stance } from '@/lib/tally';
import type { AssessmentState, Member } from '@/types';

export type Group = {
    key: string;
    title: string;
    subtitle?: string;
    color?: string;
    members: Member[];
    dropStance?: Stance;
};

const props = defineProps<{
    groups: Group[];
    stanceOf: (id: number) => Stance;
    assessmentOf: (id: number) => AssessmentState | undefined;
    selected: Set<number>;
    ourPosition: OurPosition;
    canAssess: boolean;
    /** Kanban: dropping a member on a column sets that column's stance. */
    droppable?: boolean;
    columns?: string;
    /** Instead of the stance, e.g. the official decision (D-097). */
    labelOf?: (id: number) => string;
    /** Subtotals as Ja, Nein and Enthaltung, not for or against us. */
    plain?: boolean;
}>();
const emit = defineEmits<{
    cycle: [id: number];
    set: [ids: number[], stance: Stance];
    toggle: [id: number];
    open: [id: number];
    select: [ids: number[]];
}>();

const pointer = useMemberPointer({
    cycle: (id) => emit('cycle', id),
    toggle: (id) => emit('toggle', id),
    open: (id) => emit('open', id),
});

// Plain subtotals: Ja / Nein / Enthaltung / rest.
const plainSummary = (members: Member[]) => {
    const count = (stance: Stance) =>
        members.filter((m) => props.stanceOf(m.id) === stance).length;
    const [yes, no, abstain] = [count('yes'), count('no'), count('abstain')];
    return { yes, no, abstain, other: members.length - yes - no - abstain };
};

// Subtotals per group: for us / against us / rest.
const summary = (members: Member[]) => {
    let forUs = 0;
    let against = 0;
    for (const m of members) {
        const f = stanceStyle(props.stanceOf(m.id), props.ourPosition).forUs;
        if (f === true) forUs++;
        else if (f === false) against++;
    }
    return { forUs, against, other: members.length - forUs - against };
};

// Drag & drop (kanban). Dragging a selected member moves the whole selection.
const dragOver = ref<string | null>(null);
const onDragStart = (event: DragEvent, id: number) => {
    const ids = props.selected.has(id) ? [...props.selected] : [id];
    event.dataTransfer?.setData(
        'application/x-votometer-members',
        JSON.stringify(ids),
    );
    if (event.dataTransfer) event.dataTransfer.effectAllowed = 'move';
};
const onDrop = (event: DragEvent, group: Group) => {
    dragOver.value = null;
    const raw = event.dataTransfer?.getData('application/x-votometer-members');
    if (!raw || !group.dropStance) return;
    emit('set', JSON.parse(raw) as number[], group.dropStance);
};
</script>

<template>
    <div
        class="grid gap-3"
        :class="columns ?? 'sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4'"
    >
        <section
            v-for="group in groups"
            :key="group.key"
            class="flex flex-col rounded-lg border bg-card"
            :class="{ 'ring-2 ring-ring': dragOver === group.key }"
            :data-group="group.key"
            @dragover.prevent="droppable && canAssess && (dragOver = group.key)"
            @dragleave="dragOver = dragOver === group.key ? null : dragOver"
            @drop.prevent="droppable && canAssess && onDrop($event, group)"
        >
            <header
                class="flex items-center gap-2 border-b p-2"
                :style="
                    group.color
                        ? { borderTop: `4px solid ${group.color}` }
                        : undefined
                "
            >
                <div class="min-w-0 flex-1">
                    <h3 class="truncate text-sm font-medium">
                        {{ group.title }}
                    </h3>
                    <p
                        v-if="group.subtitle"
                        class="truncate text-xs text-muted-foreground"
                    >
                        {{ group.subtitle }}
                    </p>
                </div>
                <span
                    v-if="plain"
                    class="text-xs text-muted-foreground tabular-nums"
                    >{{ group.members.length }}</span
                >
                <button
                    v-else
                    type="button"
                    class="text-xs text-muted-foreground hover:text-foreground"
                    :title="$t('tally.selectGroup')"
                    @click="
                        emit(
                            'select',
                            group.members.map((m) => m.id),
                        )
                    "
                >
                    {{ group.members.length }}
                </button>
            </header>
            <p
                v-if="plain"
                class="flex gap-2 px-2 pt-1 text-[11px] text-muted-foreground tabular-nums"
                data-test="plain-summary"
            >
                <span class="text-emerald-700 dark:text-emerald-400">{{
                    $t('tally.yesCount', {
                        count: plainSummary(group.members).yes,
                    })
                }}</span>
                <span class="text-rose-700 dark:text-rose-400">{{
                    $t('tally.noCount', {
                        count: plainSummary(group.members).no,
                    })
                }}</span>
                <span v-if="plainSummary(group.members).abstain">{{
                    $t('tally.abstainCount', {
                        count: plainSummary(group.members).abstain,
                    })
                }}</span>
                <span>{{
                    $t('tally.other', {
                        count: plainSummary(group.members).other,
                    })
                }}</span>
            </p>
            <p
                v-else-if="!droppable"
                class="flex gap-2 px-2 pt-1 text-[11px] text-muted-foreground tabular-nums"
            >
                <span class="text-emerald-700 dark:text-emerald-400">{{
                    $t('tally.forUs', { count: summary(group.members).forUs })
                }}</span>
                <span class="text-rose-700 dark:text-rose-400">{{
                    $t('tally.againstUs', {
                        count: summary(group.members).against,
                    })
                }}</span>
                <span>{{
                    $t('tally.other', { count: summary(group.members).other })
                }}</span>
            </p>
            <div class="flex min-h-12 flex-wrap content-start gap-1 p-2">
                <MemberChip
                    v-for="member in group.members"
                    :key="member.id"
                    :member="member"
                    :stance="stanceOf(member.id)"
                    :our-position="ourPosition"
                    :selected="selected.has(member.id)"
                    :has-note="!!assessmentOf(member.id)?.note"
                    :label="labelOf?.(member.id)"
                    :draggable="droppable && canAssess"
                    @click="pointer.onClick($event, member.id)"
                    @contextmenu="pointer.onContextMenu($event, member.id)"
                    @touchstart.passive="pointer.onTouchStart(member.id)"
                    @touchend="pointer.onTouchEnd()"
                    @dragstart="onDragStart($event, member.id)"
                />
            </div>
        </section>
    </div>
</template>

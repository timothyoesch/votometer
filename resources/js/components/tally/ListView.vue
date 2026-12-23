<script setup lang="ts">
import { useChairVotes } from '@/composables/useTallyMode';
import { computed, nextTick, ref } from 'vue';
import StanceBadge from '@/components/tally/StanceBadge.vue';
import { useMemberPointer } from '@/composables/useMemberPointer';
import { STANCE_KEYS } from '@/composables/useStanceStyle';
import type { OurPosition, Stance } from '@/lib/tally';
import type { AssessmentState, Member, TallyOptions } from '@/types';

type SortKey = 'name' | 'parlGroup' | 'canton' | 'stance';

const props = defineProps<{
    members: Member[];
    stanceOf: (id: number) => Stance;
    assessmentOf: (id: number) => AssessmentState | undefined;
    selected: Set<number>;
    ourPosition: OurPosition;
    options: TallyOptions;
    canAssess: boolean;
}>();
const emit = defineEmits<{
    cycle: [id: number];
    set: [ids: number[], stance: Stance];
    toggle: [id: number];
    open: [id: number];
}>();

const sort = ref<SortKey>('name');
const sorted = computed(() => {
    const key = (m: Member) =>
        sort.value === 'parlGroup'
            ? (m.parlGroup?.abbreviation ?? '~') + m.lastName
            : sort.value === 'canton'
              ? (m.canton ?? '~') + m.lastName
              : sort.value === 'stance'
                ? STANCE_KEYS.indexOf(props.stanceOf(m.id)) + m.lastName
                : m.lastName + m.firstName;
    return [...props.members].sort((a, b) =>
        String(key(a)).localeCompare(String(key(b)), 'de-CH'),
    );
});

const pointer = useMemberPointer({
    cycle: (id) => emit('cycle', id),
    toggle: (id) => emit('toggle', id),
    open: (id) => emit('open', id),
});

// Keyboard (PLAN.md §6.2): j/k or arrows move, 1–7 set the stance, space selects, enter opens.
const focus = ref(0);
const rows = ref<HTMLElement[]>([]);
const move = async (delta: number) => {
    focus.value = Math.max(
        0,
        Math.min(sorted.value.length - 1, focus.value + delta),
    );
    await nextTick();
    rows.value[focus.value]?.focus();
};
const onKey = (event: KeyboardEvent) => {
    const member = sorted.value[focus.value];
    if (!member || event.metaKey || event.ctrlKey || event.altKey) return;

    if (event.key === 'j' || event.key === 'ArrowDown') {
        event.preventDefault();
        move(1);
    } else if (event.key === 'k' || event.key === 'ArrowUp') {
        event.preventDefault();
        move(-1);
    } else if (/^[1-7]$/.test(event.key) && props.canAssess) {
        event.preventDefault();
        emit('set', [member.id], STANCE_KEYS[Number(event.key) - 1]);
        move(1);
    } else if (event.key === ' ') {
        event.preventDefault();
        emit('toggle', member.id);
    } else if (event.key === 'Enter') {
        event.preventDefault();
        emit('open', member.id);
    }
};
const chairVotes = useChairVotes();
</script>

<template>
    <div class="space-y-2">
        <p class="hidden text-xs text-muted-foreground md:block">
            {{ $t('tally.list.keyboardHelp') }}
        </p>
        <div
            class="overflow-x-auto rounded-lg border"
            role="grid"
            :aria-rowcount="sorted.length"
            @keydown="onKey"
        >
            <table class="w-full text-sm">
                <thead
                    class="bg-muted/50 text-left text-xs text-muted-foreground"
                >
                    <tr>
                        <th class="w-8 p-2">
                            <span class="sr-only">{{
                                $t('tally.list.select')
                            }}</span>
                        </th>
                        <th
                            v-for="col in [
                                'name',
                                'parlGroup',
                                'canton',
                                'stance',
                            ] as SortKey[]"
                            :key="col"
                            class="p-2"
                            :class="{
                                'hidden sm:table-cell': col === 'canton',
                            }"
                        >
                            <button
                                type="button"
                                class="font-medium hover:text-foreground"
                                :class="{ 'text-foreground': sort === col }"
                                @click="sort = col"
                            >
                                {{ $t(`tally.list.columns.${col}`) }}
                            </button>
                        </th>
                        <th class="hidden p-2 md:table-cell">
                            {{ $t('tally.list.columns.confidence') }}
                        </th>
                        <th class="hidden p-2 lg:table-cell">
                            {{ $t('tally.list.columns.note') }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="(member, i) in sorted"
                        :key="member.id"
                        :ref="
                            (el) => {
                                if (el) rows[i] = el as HTMLElement;
                            }
                        "
                        tabindex="0"
                        class="border-t outline-none focus:bg-accent"
                        :class="{ 'bg-accent/50': selected.has(member.id) }"
                        :data-member="member.id"
                        @focus="focus = i"
                    >
                        <td class="p-2">
                            <input
                                type="checkbox"
                                class="size-4"
                                :checked="selected.has(member.id)"
                                :aria-label="member.name"
                                @change="emit('toggle', member.id)"
                            />
                        </td>
                        <td class="p-2">
                            <button
                                type="button"
                                class="flex items-center gap-2 text-left hover:underline"
                                @click="emit('open', member.id)"
                            >
                                <img
                                    v-if="member.portrait"
                                    :src="member.portrait"
                                    alt=""
                                    loading="lazy"
                                    class="size-7 rounded-full object-cover"
                                />
                                <span
                                    >{{ member.lastName }} {{ member.firstName
                                    }}<span
                                        v-if="member.isPresident"
                                        class="ml-1 text-muted-foreground"
                                        :title="
                                            $t(
                                                chairVotes
                                                    ? 'tally.presidentVotes'
                                                    : 'tally.president',
                                            )
                                        "
                                        >★</span
                                    ><span
                                        v-if="member.standsInFor"
                                        class="ml-1 text-xs text-muted-foreground"
                                        data-test="stands-in-for"
                                        >{{
                                            $t('tally.standsInFor', {
                                                name: member.standsInFor,
                                            })
                                        }}</span
                                    ></span
                                >
                            </button>
                        </td>
                        <td class="p-2">
                            <span
                                class="inline-flex flex-wrap items-center gap-x-1.5 sm:flex-nowrap"
                            >
                                <span
                                    class="size-2 rounded-full"
                                    :style="{
                                        backgroundColor:
                                            member.parlGroup?.color ??
                                            '#9ca3af',
                                    }"
                                    aria-hidden="true"
                                />
                                {{ member.parlGroup?.abbreviation ?? '–' }}
                                <span
                                    v-if="member.party"
                                    class="hidden text-xs text-muted-foreground sm:inline"
                                    >{{ member.party }}</span
                                >
                                <!-- On phones instead of its own column, so that the stance fits. -->
                                <span
                                    class="text-xs text-muted-foreground sm:hidden"
                                    >{{ member.canton }}</span
                                >
                            </span>
                        </td>
                        <td class="hidden p-2 sm:table-cell">
                            {{ member.canton }}
                        </td>
                        <td class="p-2">
                            <button
                                type="button"
                                :disabled="!canAssess"
                                :aria-label="
                                    $t('tally.list.cycle', {
                                        name: member.name,
                                    })
                                "
                                data-test="cycle"
                                @click="pointer.onClick($event, member.id)"
                                @contextmenu="
                                    pointer.onContextMenu($event, member.id)
                                "
                            >
                                <StanceBadge
                                    :stance="stanceOf(member.id)"
                                    :our-position="ourPosition"
                                />
                            </button>
                        </td>
                        <td
                            class="hidden p-2 text-xs text-muted-foreground md:table-cell"
                        >
                            {{
                                [
                                    options.confidence[
                                        assessmentOf(member.id)?.confidence ??
                                            ''
                                    ],
                                    options.sources[
                                        assessmentOf(member.id)?.source ?? ''
                                    ],
                                ]
                                    .filter(Boolean)
                                    .join(' · ')
                            }}
                        </td>
                        <td
                            class="hidden max-w-xs truncate p-2 text-xs text-muted-foreground lg:table-cell"
                            :title="assessmentOf(member.id)?.note ?? ''"
                        >
                            {{ assessmentOf(member.id)?.note }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>

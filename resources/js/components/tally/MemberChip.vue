<script setup lang="ts">
import { useChairVotes } from '@/composables/useTallyMode';
import { computed } from 'vue';
import { stanceStyle } from '@/composables/useStanceStyle';
import type { OurPosition, Stance } from '@/lib/tally';
import type { Member } from '@/types';

const props = defineProps<{
    member: Member;
    stance: Stance;
    ourPosition: OurPosition;
    selected: boolean;
    hasNote?: boolean;
    draggable?: boolean;
    /** Instead of the stance, e.g. the official decision «Entschuldigt». */
    label?: string;
}>();

const style = computed(() => stanceStyle(props.stance, props.ourPosition));
const chairVotes = useChairVotes();
</script>

<template>
    <button
        type="button"
        class="inline-flex max-w-full items-center gap-1 rounded-md px-1.5 py-0.5 text-left text-xs transition-shadow select-none"
        :class="[style.chip, selected ? 'ring-2 ring-ring ring-offset-1' : '']"
        :draggable="draggable"
        :title="`${member.name} (${member.parlGroup?.abbreviation ?? '–'}, ${member.canton ?? '–'}): ${label ?? $t(`tally.stances.${stance}`)}`"
        :aria-pressed="selected"
        :data-member="member.id"
    >
        <span
            class="size-1.5 shrink-0 rounded-full"
            :style="{ backgroundColor: member.parlGroup?.color ?? '#9ca3af' }"
            aria-hidden="true"
        />
        <span class="truncate">{{ member.lastName }}</span>
        <span
            v-if="member.isPresident"
            class="opacity-70"
            :title="$t(chairVotes ? 'tally.presidentVotes' : 'tally.president')"
            >★</span
        >
        <span v-if="hasNote" class="opacity-70" aria-hidden="true">✎</span>
    </button>
</template>

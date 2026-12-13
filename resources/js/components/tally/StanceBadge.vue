<script setup lang="ts">
import { computed } from 'vue';
import { stanceStyle } from '@/composables/useStanceStyle';
import type { OurPosition, Stance } from '@/lib/tally';

const props = defineProps<{
    stance: Stance;
    ourPosition: OurPosition;
    size?: 'sm' | 'md';
}>();
const style = computed(() => stanceStyle(props.stance, props.ourPosition));
</script>

<template>
    <span
        class="inline-flex items-center justify-center rounded-full font-medium whitespace-nowrap"
        :class="[
            style.chip,
            size === 'sm' ? 'px-1.5 py-0 text-[11px]' : 'px-2 py-0.5 text-xs',
        ]"
    >
        {{ $t(`tally.stances.${stance}`) }}
    </span>
</template>

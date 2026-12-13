<script setup lang="ts">
import { computed } from 'vue';
import type { LabelChip } from '@/types';

const props = defineProps<{ label: LabelChip }>();

// Dark or light text, whichever reads better on the label colour.
const textColor = computed(() => {
    const hex = props.label.color.replace('#', '');
    const [r, g, b] = [0, 2, 4].map((i) => parseInt(hex.slice(i, i + 2), 16));
    const luminance = (0.299 * r + 0.587 * g + 0.114 * b) / 255;

    return luminance > 0.6 ? '#111827' : '#FFFFFF';
});
</script>

<template>
    <span
        class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium"
        :style="{ backgroundColor: label.color, color: textColor }"
    >
        {{ label.name }}
    </span>
</template>

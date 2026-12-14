<script setup lang="ts">
import { ref, watch } from 'vue';
import type { Mentionable } from '@/types';

const props = defineProps<{
    items: Mentionable[];
    command: (item: { id: number; label: string }) => void;
}>();

const index = ref(0);
watch(
    () => props.items,
    () => (index.value = 0),
);

const select = (i: number) => {
    const item = props.items[i];
    if (item) props.command({ id: item.id, label: item.name });
};

// Called by the editor for arrow keys and enter.
const onKeyDown = (event: KeyboardEvent): boolean => {
    if (event.key === 'ArrowDown')
        index.value = (index.value + 1) % Math.max(1, props.items.length);
    else if (event.key === 'ArrowUp')
        index.value =
            (index.value - 1 + props.items.length) %
            Math.max(1, props.items.length);
    else if (event.key === 'Enter' || event.key === 'Tab') select(index.value);
    else return false;
    return true;
};

defineExpose({ onKeyDown });
</script>

<template>
    <div
        class="max-h-56 min-w-48 overflow-y-auto rounded-md border bg-popover p-1 text-sm shadow-md"
        role="listbox"
    >
        <p v-if="items.length === 0" class="px-2 py-1 text-muted-foreground">
            {{ $t('comments.noMatches') }}
        </p>
        <button
            v-for="(item, i) in items"
            :key="item.id"
            type="button"
            role="option"
            :aria-selected="i === index"
            class="block w-full rounded px-2 py-1 text-left"
            :class="i === index ? 'bg-accent text-accent-foreground' : ''"
            @mousedown.prevent="select(i)"
        >
            {{ item.name }}
        </button>
    </div>
</template>

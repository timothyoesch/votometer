<script setup lang="ts">
import { Loader2 } from '@lucide/vue';

/** While a public page waits for the parliament sources (D-109). */
defineProps<{
    state: 'loading' | 'throttled' | 'failed' | 'missing' | string;
}>();
</script>

<template>
    <p
        class="flex items-center gap-2 rounded-lg border p-4 text-sm"
        :class="state === 'loading' ? '' : 'text-muted-foreground'"
        role="status"
        aria-live="polite"
        :data-test="`state-${state}`"
    >
        <Loader2 v-if="state === 'loading'" class="size-4 animate-spin" />
        {{ $t(`public.states.${state}`) }}
    </p>
</template>

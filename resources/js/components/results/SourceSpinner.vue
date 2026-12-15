<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { Spinner } from '@/components/ui/spinner';

/** Waiting for the parliament services. Says so when it takes long. */
defineProps<{ label: string }>();

const slow = ref(false);
let timer: ReturnType<typeof setTimeout>;
onMounted(() => (timer = setTimeout(() => (slow.value = true), 6000)));
onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <p
        class="flex items-center gap-2 text-sm text-muted-foreground"
        role="status"
    >
        <Spinner /> {{ label }}
        <template v-if="slow">{{ $t('results.create.slow') }}</template>
    </p>
</template>

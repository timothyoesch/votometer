<script setup lang="ts">
import { Lock } from '@lucide/vue';
import { computed } from 'vue';
import { t } from '@/i18n';

/**
 * «Sichtbar für Kreis …» on a Kommissions-Entscheid (D-103).
 */
const props = defineProps<{ circles: string[] }>();

const label = computed(() =>
    props.circles.length
        ? t('votes.committee.visibleFor', { circles: props.circles.join(', ') })
        : t('votes.committee.visibleForNone'),
);
</script>

<template>
    <span
        class="inline-flex items-center gap-1 rounded-full border border-amber-300 bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200"
        data-test="committee-lock"
    >
        <Lock class="size-3" aria-hidden="true" />
        {{ label }}
    </span>
</template>

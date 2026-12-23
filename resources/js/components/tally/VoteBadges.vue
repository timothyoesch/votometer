<script setup lang="ts">
import CommitteeLock from '@/components/tally/CommitteeLock.vue';
import type { VoteItem } from '@/types';

/**
 * Type and status of an Entscheid (D-101). «Abstimmung» and «Geplant» are
 * the usual case and stay quiet unless asked for.
 */
withDefaults(
    defineProps<{
        vote: Pick<VoteItem, 'type' | 'typeLabel' | 'status' | 'statusLabel'> &
            Partial<Pick<VoteItem, 'committee'>>;
        /** Also show «Geplant» (e.g. in the header). */
        always?: boolean;
    }>(),
    { always: false },
);

const statusClass: Record<VoteItem['status'], string> = {
    geplant: 'border text-muted-foreground',
    eingereicht: 'bg-sky-100 text-sky-900 dark:bg-sky-950 dark:text-sky-200',
    entschieden:
        'bg-emerald-100 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200',
    zurueckgezogen: 'bg-muted text-muted-foreground',
};
</script>

<template>
    <span class="inline-flex flex-wrap items-center gap-1">
        <template v-if="vote.committee">
            <span
                class="rounded-full border px-2 py-0.5 text-xs font-medium"
                :title="vote.committee.name"
                data-test="vote-committee"
                >{{ vote.committee.abbreviation }}</span
            >
            <CommitteeLock :circles="vote.committee.circles" />
        </template>
        <span
            v-if="vote.type === 'antrag'"
            class="rounded-full border border-violet-300 px-2 py-0.5 text-xs font-medium text-violet-800 dark:border-violet-800 dark:text-violet-300"
            data-test="vote-type"
            >{{ vote.typeLabel }}</span
        >
        <span
            v-if="always || vote.status !== 'geplant'"
            class="rounded-full px-2 py-0.5 text-xs font-medium"
            :class="statusClass[vote.status]"
            data-test="vote-status"
            >{{ vote.statusLabel }}</span
        >
    </span>
</template>

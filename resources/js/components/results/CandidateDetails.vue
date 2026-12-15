<script setup lang="ts">
import { formatDateTime } from '@/composables/useFormat';
import type { ResultCandidate } from '@/types';

/** One vote of the council, so that people recognise it. */
defineProps<{ candidate: ResultCandidate; showCouncil?: boolean }>();
</script>

<template>
    <span class="block min-w-0 space-y-0.5">
        <span class="block font-medium">{{
            candidate.subject ?? $t('results.noSubject')
        }}</span>
        <span class="block text-xs text-muted-foreground">
            {{
                [
                    showCouncil
                        ? $t(`results.councils.${candidate.council}`)
                        : '',
                    candidate.votedAt ? formatDateTime(candidate.votedAt) : '',
                    candidate.reference,
                    candidate.billNumber
                        ? $t('results.bill', { number: candidate.billNumber })
                        : '',
                ]
                    .filter(Boolean)
                    .join(' · ')
            }}
        </span>
        <span v-if="candidate.meaningYes" class="block text-xs"
            >{{ $t('tally.stances.yes') }}: {{ candidate.meaningYes }}</span
        >
        <span v-if="candidate.meaningNo" class="block text-xs"
            >{{ $t('tally.stances.no') }}: {{ candidate.meaningNo }}</span
        >
    </span>
</template>

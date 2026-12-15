<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import CandidateDetails from '@/components/results/CandidateDetails.vue';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { formatDateTime } from '@/composables/useFormat';
import { candidateKey } from '@/lib/results';
import type { ResultCandidate } from '@/types';

/** Votes of the council to choose from; with many, they can be searched. */
const props = defineProps<{
    candidates: ResultCandidate[];
    showCouncil?: boolean;
}>();
const chosen = defineModel<ResultCandidate | null>({ default: null });

const search = ref('');
const found = computed(() => {
    const words = search.value.toLowerCase().split(/\s+/).filter(Boolean);
    return props.candidates.filter((c) => {
        const text = [
            c.subject,
            c.meaningYes,
            c.meaningNo,
            c.reference,
            c.votedAt ? formatDateTime(c.votedAt) : '',
        ]
            .join(' ')
            .toLowerCase();
        return words.every((word) => text.includes(word));
    });
});

// A choice that the search hides must not be added by accident.
watch(found, (list) => {
    const key = chosen.value && candidateKey(chosen.value);
    if (key && !list.some((c) => candidateKey(c) === key)) chosen.value = null;
});
</script>

<template>
    <div class="space-y-3">
        <Input
            v-if="candidates.length > 5"
            v-model="search"
            type="search"
            :placeholder="$t('results.create.search')"
            :aria-label="$t('results.create.search')"
            @keydown.enter.prevent
        />
        <p
            v-if="found.length === 0"
            class="text-sm text-muted-foreground"
            role="status"
        >
            {{ $t('results.create.noMatch') }}
        </p>
        <ul
            v-else
            class="max-h-96 divide-y overflow-y-auto rounded-lg border text-sm"
            data-test="result-candidates"
        >
            <li v-for="c in found" :key="candidateKey(c)">
                <label
                    class="flex cursor-pointer items-start gap-3 p-3 hover:bg-muted/50 has-[:checked]:bg-muted/50"
                >
                    <input
                        v-model="chosen"
                        type="radio"
                        name="candidate"
                        class="mt-1"
                        :value="c"
                    />
                    <CandidateDetails
                        class="flex-1"
                        :candidate="c"
                        :show-council="showCouncil"
                    />
                    <Badge v-if="c.resultId" variant="secondary">{{
                        $t('results.create.added')
                    }}</Badge>
                </label>
            </li>
        </ul>
    </div>
</template>

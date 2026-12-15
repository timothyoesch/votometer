<script setup lang="ts">
import { computed, ref } from 'vue';
import StanceBadge from '@/components/tally/StanceBadge.vue';
import { Input } from '@/components/ui/input';
import { stanceStyle } from '@/composables/useStanceStyle';
import type { OurPosition, Stance } from '@/lib/tally';
import type { OfficialDecision, ResultMatch, ResultRow } from '@/types';

/** Expected against actual vote, member by member. */
const props = defineProps<{ rows: ResultRow[]; ourPosition: OurPosition }>();

const MATCHES: ResultMatch[] = [
    'surprise',
    'deviation',
    'hit',
    'open',
    'not_rated',
];
const filter = ref<ResultMatch | 'all'>('all');
const q = ref('');

const countOf = (match: ResultMatch | 'all') =>
    match === 'all'
        ? props.rows.length
        : props.rows.filter((r) => r.match === match).length;
const options = computed(() => [
    'all' as const,
    ...MATCHES.filter((m) => countOf(m) > 0),
]);

// Surprises first: they are what one looks for.
const shown = computed(() => {
    const needle = q.value.trim().toLowerCase();
    return props.rows
        .filter(
            (r) =>
                (filter.value === 'all' || r.match === filter.value) &&
                (!needle ||
                    `${r.name} ${r.canton ?? ''} ${r.parlGroup?.abbreviation ?? ''}`
                        .toLowerCase()
                        .includes(needle)),
        )
        .sort(
            (a, b) =>
                MATCHES.indexOf(a.match) - MATCHES.indexOf(b.match) ||
                a.name.localeCompare(b.name, 'de-CH'),
        );
});

const AS_STANCE: Partial<Record<OfficialDecision, Stance>> = {
    yes: 'yes',
    no: 'no',
    abstain: 'abstain',
};
const decisionClass = (decision: OfficialDecision) =>
    stanceStyle(AS_STANCE[decision] ?? 'absent', props.ourPosition).chip;
const MATCH_CLASS: Record<ResultMatch, string> = {
    hit: 'text-emerald-700 dark:text-emerald-400',
    surprise: 'font-semibold text-rose-700 dark:text-rose-400',
    deviation: 'text-amber-700 dark:text-amber-400',
    open: 'text-muted-foreground',
    not_rated: 'text-muted-foreground',
};
</script>

<template>
    <section class="space-y-3">
        <div class="flex flex-wrap items-center gap-2">
            <Input
                v-model="q"
                type="search"
                class="w-full sm:w-64"
                :placeholder="$t('results.search')"
                :aria-label="$t('results.search')"
            />
            <button
                v-for="option in options"
                :key="option"
                type="button"
                class="rounded-full border px-2.5 py-0.5 text-xs"
                :class="
                    filter === option
                        ? 'border-foreground bg-foreground text-background'
                        : 'text-muted-foreground hover:text-foreground'
                "
                :aria-pressed="filter === option"
                :data-test="`result-filter-${option}`"
                @click="filter = option"
            >
                {{
                    option === 'all'
                        ? $t('common.all')
                        : $t(`results.matches.${option}`)
                }}
                ({{ countOf(option) }})
            </button>
        </div>
        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm" data-test="result-table">
                <thead
                    class="bg-muted/50 text-left text-xs text-muted-foreground"
                >
                    <tr>
                        <th class="p-2 font-medium">
                            {{ $t('tally.list.columns.name') }}
                        </th>
                        <th class="p-2 font-medium">
                            {{ $t('results.expected') }}
                        </th>
                        <th class="p-2 font-medium">
                            {{ $t('results.voted') }}
                        </th>
                        <th class="p-2 font-medium max-sm:hidden">
                            {{ $t('results.comparison') }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in shown" :key="r.personId" class="border-t">
                        <td class="p-2">
                            {{ r.name }}
                            <span class="block text-xs text-muted-foreground">
                                <span
                                    v-if="r.parlGroup"
                                    class="mr-0.5 inline-block size-2 rounded-full"
                                    :style="{
                                        backgroundColor: r.parlGroup.color,
                                    }"
                                    aria-hidden="true"
                                />
                                {{
                                    [r.parlGroup?.abbreviation, r.canton]
                                        .filter(Boolean)
                                        .join(' · ')
                                }}
                                <span
                                    class="sm:hidden"
                                    :class="MATCH_CLASS[r.match]"
                                >
                                    · {{ $t(`results.match.${r.match}`) }}</span
                                >
                            </span>
                        </td>
                        <td class="p-2">
                            <StanceBadge
                                :stance="r.stance"
                                :our-position="ourPosition"
                            />
                        </td>
                        <td class="p-2">
                            <span
                                class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap"
                                :class="decisionClass(r.decision)"
                                >{{
                                    $t(`results.decisions.${r.decision}`)
                                }}</span
                            >
                        </td>
                        <td
                            class="p-2 max-sm:hidden"
                            :class="MATCH_CLASS[r.match]"
                        >
                            {{ $t(`results.match.${r.match}`) }}
                        </td>
                    </tr>
                    <tr v-if="shown.length === 0">
                        <td
                            colspan="4"
                            class="p-4 text-center text-muted-foreground"
                        >
                            {{ $t('results.noRows') }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>

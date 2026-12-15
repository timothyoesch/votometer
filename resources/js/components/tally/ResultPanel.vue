<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Landmark } from '@lucide/vue';
import { computed, ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import AssignResultDialog from '@/components/results/AssignResultDialog.vue';
import { Button } from '@/components/ui/button';
import { useAffairRoutes } from '@/composables/useAffairRoutes';
import { formatDateTime } from '@/composables/useFormat';
import { destroy as destroyResult } from '@/routes/workspaces/affairs/votes/result';
import { create as createResult } from '@/routes/workspaces/affairs/results';
import type { OfficialResult, ResultItem, VoteItem } from '@/types';

/** The official result and how close each scenario came; or the offer to link it. */
const props = defineProps<{
    params: { workspace: string; affair: string; vote: string };
    vote: VoteItem;
    result: OfficialResult | null;
    /** Results of the affair in this council, to link one. */
    results: ResultItem[];
    scenarioId: string;
    canLink: boolean;
}>();
const emit = defineEmits<{ scenario: [id: string] }>();

const routes = useAffairRoutes();
const linkOpen = ref(false);
const unlinkOpen = ref(false);

// Nothing to link before the vote took place.
const today = new Intl.DateTimeFormat('sv-SE', {
    timeZone: 'Europe/Zurich',
}).format(new Date());
const offer = computed(
    () =>
        props.canLink &&
        props.result === null &&
        (!props.vote.plannedDate ||
            props.vote.plannedDate.slice(0, 10) <= today),
);

const tone = computed(() =>
    props.result?.forUs == null
        ? 'border-amber-400'
        : props.result.forUs
          ? 'border-emerald-500'
          : 'border-rose-500',
);

// Nothing to choose from yet: straight to adding one.
const link = () => {
    if (props.results.length > 0) {
        linkOpen.value = true;
        return;
    }
    const { vote, ...affair } = props.params;
    router.visit(createResult(affair, { query: { vote } }).url);
};

const unlink = () => {
    unlinkOpen.value = false;
    router.delete(destroyResult(props.params).url, { preserveScroll: true });
};
</script>

<template>
    <div
        v-if="offer"
        class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-dashed p-3 text-sm"
    >
        <p class="text-muted-foreground">{{ $t('results.offer') }}</p>
        <Button
            variant="outline"
            size="sm"
            data-test="link-result"
            @click="link"
        >
            <Landmark class="size-4" />{{ $t('results.assign.open') }}
        </Button>
    </div>

    <section
        v-else-if="result"
        class="space-y-3 rounded-xl border-l-4 bg-card p-4 shadow-xs"
        :class="tone"
        data-test="result-panel"
        :aria-label="$t('results.heading')"
    >
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div class="min-w-64 flex-1">
                <p class="text-sm text-muted-foreground">
                    {{ $t('results.heading')
                    }}<template v-if="result.votedAt">
                        · {{ formatDateTime(result.votedAt) }}</template
                    >
                </p>
                <p class="mt-1 flex flex-wrap items-baseline gap-x-3 gap-y-1">
                    <span class="text-3xl font-semibold tabular-nums"
                        >{{ result.yes }} {{ $t('tally.stances.yes') }} :
                        {{ result.no }} {{ $t('tally.stances.no') }}</span
                    >
                    <span class="text-sm text-muted-foreground"
                        >({{
                            $t('results.rest', {
                                abstain: result.abstain,
                                absent: result.absent,
                            })
                        }})</span
                    >
                </p>
                <p class="mt-2 font-medium">
                    → {{ $t(`results.outcomes.${result.outcome}`) }}
                    <span
                        v-if="result.forUs !== null"
                        class="ml-1 text-sm font-normal"
                        :class="
                            result.forUs
                                ? 'text-emerald-700 dark:text-emerald-400'
                                : 'text-rose-700 dark:text-rose-400'
                        "
                        >·
                        {{
                            $t(
                                result.forUs
                                    ? 'results.forUs'
                                    : 'results.againstUs',
                            )
                        }}</span
                    >
                </p>
            </div>
            <div class="flex flex-wrap gap-1">
                <Button variant="ghost" size="sm" as-child
                    ><Link
                        :href="routes.result({ ...params, result: result.id })"
                        data-test="open-result"
                        >{{ $t('results.open') }}</Link
                    ></Button
                >
                <template v-if="canLink">
                    <Button
                        variant="ghost"
                        size="sm"
                        data-test="change-result"
                        @click="link"
                        >{{ $t('results.change') }}</Button
                    >
                    <Button
                        variant="ghost"
                        size="sm"
                        data-test="unlink-result"
                        @click="unlinkOpen = true"
                        >{{ $t('results.unlink.open') }}</Button
                    >
                </template>
            </div>
        </div>

        <dl class="space-y-0.5 text-xs text-muted-foreground">
            <div v-if="result.subject">
                <dt class="inline">{{ $t('results.subject') }}:</dt>
                {{ ' ' }}
                <dd class="inline">{{ result.subject }}</dd>
            </div>
            <div v-if="result.meaningYes">
                <dt class="inline">{{ $t('tally.stances.yes') }}:</dt>
                {{ ' ' }}
                <dd class="inline">{{ result.meaningYes }}</dd>
            </div>
            <div v-if="result.meaningNo">
                <dt class="inline">{{ $t('tally.stances.no') }}:</dt>
                {{ ' ' }}
                <dd class="inline">{{ result.meaningNo }}</dd>
            </div>
        </dl>

        <div class="overflow-x-auto">
            <table class="w-full text-sm" data-test="scenario-accuracy">
                <caption class="sr-only">
                    {{ $t('results.overview') }}
                </caption>
                <thead class="text-left text-xs text-muted-foreground">
                    <tr>
                        <th class="py-1 pr-3 font-medium">
                            {{ $t('scenarios.label') }}
                        </th>
                        <th class="px-3 py-1 text-right font-medium">
                            {{ $t('results.expected') }}
                        </th>
                        <th class="px-3 py-1 text-right font-medium">
                            {{ $t('results.accuracy') }}
                        </th>
                        <th
                            class="px-3 py-1 text-right font-medium max-sm:hidden"
                        >
                            {{ $t('results.matches.surprise') }}
                        </th>
                        <th
                            class="px-3 py-1 text-right font-medium max-sm:hidden"
                        >
                            {{ $t('results.matches.deviation') }}
                        </th>
                        <th
                            class="py-1 pl-3 text-right font-medium max-sm:hidden"
                        >
                            {{ $t('results.matches.open') }}
                        </th>
                    </tr>
                </thead>
                <tbody class="tabular-nums">
                    <tr
                        v-for="s in result.scenarios"
                        :key="s.id"
                        class="border-t"
                        :class="{ 'bg-muted/50': s.id === scenarioId }"
                    >
                        <th class="py-1.5 pr-3 text-left font-normal">
                            <span v-if="s.id === scenarioId" aria-current="true"
                                ><strong>{{ s.name }}</strong></span
                            >
                            <button
                                v-else
                                type="button"
                                class="underline-offset-2 hover:underline"
                                @click="emit('scenario', s.id)"
                            >
                                {{ s.name }}
                            </button>
                            {{ s.isMain ? '★' : '' }}
                            <span
                                class="block text-xs text-muted-foreground sm:hidden"
                                >{{
                                    $t('results.compact', {
                                        surprises: s.surprises,
                                        deviations: s.deviations,
                                        open: s.open,
                                    })
                                }}</span
                            >
                            <span
                                v-if="s.changedLater"
                                class="block text-xs text-amber-700 dark:text-amber-400"
                                data-test="changed-later"
                                >{{ $t('results.changedLater') }}</span
                            >
                        </th>
                        <td class="px-3 py-1.5 text-right whitespace-nowrap">
                            {{ s.expected.yes }} : {{ s.expected.no }}
                        </td>
                        <td class="px-3 py-1.5 text-right whitespace-nowrap">
                            <template v-if="s.accuracy !== null"
                                ><strong>{{ s.accuracy }} %</strong>
                                <span class="text-xs text-muted-foreground">
                                    ({{ s.hits }}/{{ s.rated }})</span
                                ></template
                            >
                            <template v-else>–</template>
                        </td>
                        <td class="px-3 py-1.5 text-right max-sm:hidden">
                            {{ s.surprises }}
                        </td>
                        <td class="px-3 py-1.5 text-right max-sm:hidden">
                            {{ s.deviations }}
                        </td>
                        <td class="py-1.5 pl-3 text-right max-sm:hidden">
                            {{ s.open }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <p class="text-xs text-muted-foreground">
            {{ $t('results.explain') }}
            <template v-if="result.notInCouncil > 0">{{
                $t(
                    'results.notInCouncil',
                    { count: result.notInCouncil },
                    result.notInCouncil,
                )
            }}</template>
        </p>
        <p class="text-xs text-muted-foreground">
            <a
                v-if="result.source === 'openparldata'"
                href="https://openparldata.ch"
                target="_blank"
                rel="noopener noreferrer"
                class="hover:underline"
                >{{ $t('results.sources.openparldata') }}</a
            >
            <template v-else>{{ $t('results.sources.odata') }}</template>
        </p>
    </section>

    <AssignResultDialog
        v-if="canLink"
        v-model:open="linkOpen"
        :params="params"
        :vote="vote"
        :results="results"
        :current="result?.id ?? null"
    />
    <ConfirmDialog
        v-model:open="unlinkOpen"
        :title="$t('results.unlink.title')"
        :description="$t('results.unlink.description')"
        :confirm-label="$t('results.unlink.confirm')"
        @confirm="unlink"
    />
</template>

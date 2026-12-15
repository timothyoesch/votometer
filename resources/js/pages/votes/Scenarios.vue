<script setup lang="ts">
import { Head, Link, router, setLayoutProps, usePage } from '@inertiajs/vue3';
import { BadgeCheck, GitBranch, Lock, Plus, Snowflake } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import ScenarioMenu from '@/components/tally/ScenarioMenu.vue';
import StanceBadge from '@/components/tally/StanceBadge.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useAffairRoutes } from '@/composables/useAffairRoutes';
import { formatDateTime } from '@/composables/useFormat';
import { t } from '@/i18n';
import type { Outcome } from '@/lib/tally';
import { index as affairsIndex } from '@/routes/workspaces/affairs';
import type { ScenarioRow, Stance, VoteItem } from '@/types';

const props = defineProps<{
    affair: { id: string; title: string; shortNumber: string | null };
    vote: VoteItem;
    scenarios: ScenarioRow[];
    /** IDs of the scenarios compared below, in the order of the list. */
    compare: string[];
    /** Members on whom they differ; stances in the order of «compare». */
    differences: {
        personId: number;
        name: string;
        canton: string | null;
        parlGroup: { abbreviation: string; color: string } | null;
        stances: Stance[];
    }[];
    maxCompared: number;
    canCreate: boolean;
}>();

const page = usePage();
const routes = useAffairRoutes();
const slug = page.props.currentWorkspace?.slug ?? '';
const params = {
    workspace: slug,
    affair: props.affair.id,
    vote: props.vote.id,
};

setLayoutProps({
    breadcrumbs: [
        ...(routes.isGuest
            ? []
            : [{ title: t('nav.affairs'), href: affairsIndex(slug) }]),
        {
            title: props.affair.shortNumber ?? props.affair.title,
            href: routes.affair(params),
        },
        {
            title: `${props.vote.council} – ${props.vote.title}`,
            href: routes.vote(params),
        },
        {
            title: t('scenarios.list.title'),
            href: routes.scenarioList(params),
        },
    ],
});

const frozen = computed(() => props.vote.result !== null);
const open = (s: ScenarioRow) =>
    s.isMain
        ? routes.vote(params)
        : routes.scenario({ ...params, scenario: s.id });

const resultText = (o: Outcome) =>
    o.result === 'tie' ? 'tie' : `${o.narrow ? 'narrow_' : ''}${o.result}`;

// --- Comparison: the selection lives in the URL, so it can be shared ----------
const selected = ref([...props.compare]);
watch(
    () => props.compare,
    (ids) => (selected.value = [...ids]),
);
const updateComparison = () =>
    router.visit(routes.scenarioList(params, selected.value), {
        only: ['compare', 'differences'],
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
const compared = computed(() =>
    props.compare
        .map((id) => props.scenarios.find((s) => s.id === id))
        .filter((s): s is ScenarioRow => s !== undefined),
);
</script>

<template>
    <Head :title="$t('scenarios.list.title')" />

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-6 p-4 md:p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <Heading
                :title="$t('scenarios.list.title')"
                :description="`${vote.council} – ${vote.title}`"
                class="mb-0!"
            />
            <Button v-if="canCreate" as-child>
                <Link
                    :href="routes.createScenario(params)"
                    data-test="new-scenario"
                    ><Plus class="size-4" />{{ $t('scenarios.new') }}</Link
                >
            </Button>
        </div>

        <Badge v-if="frozen" variant="outline" :title="$t('results.frozenHelp')"
            ><Snowflake class="size-3" />{{ $t('results.frozen') }}</Badge
        >

        <div class="space-y-2">
            <p
                v-if="scenarios.length > 1"
                class="text-sm text-muted-foreground"
            >
                {{ $t('scenarios.list.help', { max: maxCompared }) }}
            </p>
            <div class="rounded-lg border">
                <table class="w-full text-sm" data-test="scenario-list">
                    <thead
                        class="bg-muted/50 text-left text-xs text-muted-foreground"
                    >
                        <tr>
                            <th v-if="scenarios.length > 1" class="w-8 p-2">
                                <span class="sr-only">{{
                                    $t('scenarios.compare')
                                }}</span>
                            </th>
                            <th class="p-2 font-medium">
                                {{ $t('scenarios.label') }}
                            </th>
                            <th class="p-2 font-medium">
                                {{ $t('scenarios.list.expected') }}
                            </th>
                            <th
                                class="p-2 text-right font-medium max-sm:hidden"
                            >
                                {{ $t('scenarios.list.open') }}
                            </th>
                            <th class="p-2 font-medium max-md:hidden">
                                {{ $t('scenarios.list.changed') }}
                            </th>
                            <th class="w-12 p-2">
                                <span class="sr-only">{{
                                    $t('scenarios.actions')
                                }}</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="s in scenarios"
                            :key="s.id"
                            class="border-t align-top"
                        >
                            <td v-if="scenarios.length > 1" class="p-2 pt-3">
                                <input
                                    v-model="selected"
                                    type="checkbox"
                                    class="size-4"
                                    :value="s.id"
                                    :disabled="
                                        !selected.includes(s.id) &&
                                        selected.length >= maxCompared
                                    "
                                    :aria-label="
                                        $t('scenarios.list.select', {
                                            name: s.name,
                                        })
                                    "
                                    @change="updateComparison"
                                />
                            </td>
                            <td class="space-y-1 p-2 pt-2.5">
                                <p>
                                    <Link
                                        :href="open(s)"
                                        class="font-medium hover:underline"
                                        >{{ s.name }}</Link
                                    ><span
                                        v-if="s.isMain"
                                        :title="$t('scenarios.main')"
                                    >
                                        ★</span
                                    >
                                </p>
                                <p
                                    v-if="s.description"
                                    class="text-muted-foreground"
                                >
                                    {{ s.description }}
                                </p>
                                <div class="flex flex-wrap gap-1">
                                    <Badge
                                        v-if="s.parentName"
                                        variant="outline"
                                        class="max-w-full whitespace-normal"
                                        ><GitBranch class="size-3" />{{
                                            $t('scenarios.branchOf', {
                                                name: s.parentName,
                                            })
                                        }}</Badge
                                    >
                                    <Badge
                                        v-if="s.lockedAt"
                                        variant="outline"
                                        class="max-w-full whitespace-normal"
                                        :title="formatDateTime(s.lockedAt)"
                                        ><Lock class="size-3" />{{
                                            $t('scenarios.lockedBy', {
                                                name: s.lockedBy ?? '?',
                                            })
                                        }}</Badge
                                    >
                                    <Badge
                                        v-if="s.verification"
                                        :variant="
                                            s.verification.outdated
                                                ? 'destructive'
                                                : 'secondary'
                                        "
                                        class="max-w-full whitespace-normal"
                                        :title="s.verification.comment ?? ''"
                                        ><BadgeCheck class="size-3" />{{
                                            $t(
                                                s.verification.outdated
                                                    ? 'scenarios.verifiedOutdated'
                                                    : 'scenarios.verified',
                                                {
                                                    name:
                                                        s.verification.by ??
                                                        '?',
                                                    date: formatDateTime(
                                                        s.verification.at,
                                                    ),
                                                },
                                            )
                                        }}</Badge
                                    >
                                </div>
                            </td>
                            <td class="p-2 pt-2.5">
                                <span
                                    class="font-medium whitespace-nowrap tabular-nums"
                                    >{{ s.expected.yes }} :
                                    {{ s.expected.no }}</span
                                >
                                <span
                                    class="block text-xs"
                                    :class="
                                        s.expected.for_us === null
                                            ? 'text-muted-foreground'
                                            : s.expected.for_us
                                              ? 'text-emerald-700 dark:text-emerald-400'
                                              : 'text-rose-700 dark:text-rose-400'
                                    "
                                    >{{
                                        $t(
                                            `tally.results.${resultText(s.expected)}`,
                                        )
                                    }}</span
                                >
                                <span
                                    class="block text-xs text-muted-foreground sm:hidden"
                                    >{{ $t('scenarios.list.open') }}:
                                    {{ s.open }}</span
                                >
                            </td>
                            <td
                                class="p-2 pt-2.5 text-right tabular-nums max-sm:hidden"
                            >
                                {{ s.open }}
                            </td>
                            <td
                                class="p-2 pt-2.5 text-xs text-muted-foreground max-md:hidden"
                            >
                                <template v-if="s.changedAt">{{
                                    $t('scenarios.list.changedBy', {
                                        date: formatDateTime(s.changedAt),
                                        name: s.changedBy ?? '?',
                                    })
                                }}</template>
                                <template v-else-if="s.createdAt">{{
                                    $t('scenarios.list.created', {
                                        date: formatDateTime(s.createdAt),
                                    })
                                }}</template>
                            </td>
                            <td class="p-2">
                                <ScenarioMenu
                                    :params="params"
                                    :scenario="s"
                                    :can="s.can"
                                    :can-create="canCreate"
                                    in-list
                                />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <section
            v-if="compared.length > 1"
            class="space-y-2"
            data-test="comparison"
        >
            <h2 class="font-medium">{{ $t('scenarios.list.comparison') }}</h2>
            <p class="text-sm text-muted-foreground" aria-live="polite">
                {{
                    differences.length === 0
                        ? $t('scenarios.noDifferences')
                        : $t(
                              'scenarios.list.differences',
                              { count: differences.length },
                              differences.length,
                          )
                }}
            </p>
            <div
                v-if="differences.length"
                class="overflow-x-auto rounded-lg border"
            >
                <table class="w-full text-sm" data-test="compare-diff">
                    <thead
                        class="bg-muted/50 text-left text-xs text-muted-foreground"
                    >
                        <tr>
                            <th class="p-2 font-medium">
                                {{ $t('tally.list.columns.name') }}
                            </th>
                            <th
                                v-for="s in compared"
                                :key="s.id"
                                class="p-2 font-medium"
                            >
                                {{ s.name }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in differences"
                            :key="row.personId"
                            class="border-t"
                        >
                            <td class="p-2">
                                {{ row.name }}
                                <span
                                    class="block text-xs text-muted-foreground"
                                >
                                    <span
                                        v-if="row.parlGroup"
                                        class="mr-0.5 inline-block size-2 rounded-full"
                                        :style="{
                                            backgroundColor:
                                                row.parlGroup.color,
                                        }"
                                        aria-hidden="true"
                                    />
                                    {{
                                        [
                                            row.parlGroup?.abbreviation,
                                            row.canton,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')
                                    }}
                                </span>
                            </td>
                            <td
                                v-for="(stance, i) in row.stances"
                                :key="compare[i]"
                                class="p-2"
                            >
                                <StanceBadge
                                    :stance="stance"
                                    :our-position="vote.ourPosition"
                                />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>

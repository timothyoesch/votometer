<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import {
    BadgeCheck,
    GitBranch,
    List,
    Lock,
    Scale,
    Snowflake,
    Star,
} from '@lucide/vue';
import { computed } from 'vue';
import NativeSelect from '@/components/NativeSelect.vue';
import ScenarioMenu from '@/components/tally/ScenarioMenu.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useAffairRoutes } from '@/composables/useAffairRoutes';
import { formatDateTime } from '@/composables/useFormat';
import type {
    ScenarioDetail,
    ScenarioPermissions,
    ScenarioSummary,
} from '@/types';

const props = defineProps<{
    params: { workspace: string; affair: string; vote: string };
    scenario: ScenarioDetail;
    scenarios: ScenarioSummary[];
    can: ScenarioPermissions;
    /** The vote has its official result: nothing can be changed any more. */
    frozen: boolean;
}>();
const routes = useAffairRoutes();
const emit = defineEmits<{ comment: [] }>();

const switchTo = (id: string | undefined) => {
    if (!id || id === props.scenario.id) return;
    const target = props.scenarios.find((s) => s.id === id);
    router.visit(
        target?.isMain
            ? routes.vote(props.params)
            : routes.scenario({ ...props.params, scenario: id }),
        { preserveState: false },
    );
};

// Compare with the main scenario, or the main one with the newest.
const compareUrl = computed(() => {
    const other = props.scenario.isMain
        ? props.scenarios.at(-1)
        : props.scenarios.find((s) => s.isMain);
    return routes.scenarioList(
        props.params,
        other ? [props.scenario.id, other.id] : [],
    );
});
</script>

<template>
    <div
        class="flex flex-wrap items-center gap-2 rounded-lg border bg-card p-2"
        data-test="scenario-bar"
    >
        <label class="sr-only" for="scenario-select">{{
            $t('scenarios.label')
        }}</label>
        <NativeSelect
            id="scenario-select"
            class="w-auto min-w-40"
            :model-value="scenario.id"
            :options="
                Object.fromEntries(
                    scenarios.map((s) => [
                        s.id,
                        `${s.name}${s.isMain ? ' ★' : ''}${s.locked && !frozen ? ' 🔒' : ''}`,
                    ]),
                )
            "
            @update:model-value="switchTo"
        />
        <Badge v-if="scenario.isMain" variant="secondary"
            ><Star class="size-3" />{{ $t('scenarios.main') }}</Badge
        >
        <Badge v-if="scenario.parentName" variant="outline"
            ><GitBranch class="size-3" />{{
                $t('scenarios.branchOf', { name: scenario.parentName })
            }}</Badge
        >
        <Badge
            v-if="frozen"
            variant="outline"
            :title="$t('results.frozenHelp')"
            data-test="frozen"
            ><Snowflake class="size-3" />{{ $t('results.frozen') }}</Badge
        >
        <Badge
            v-else-if="scenario.locked"
            variant="outline"
            :title="scenario.lockedAt ? formatDateTime(scenario.lockedAt) : ''"
        >
            <Lock class="size-3" />{{
                $t('scenarios.lockedBy', { name: scenario.lockedBy ?? '?' })
            }}
        </Badge>
        <Badge
            v-if="scenario.verification"
            :variant="
                scenario.verification.outdated ? 'destructive' : 'secondary'
            "
            :title="scenario.verification.comment ?? ''"
            data-test="verification"
        >
            <BadgeCheck class="size-3" />
            {{
                $t(
                    scenario.verification.outdated
                        ? 'scenarios.verifiedOutdated'
                        : 'scenarios.verified',
                    {
                        name: scenario.verification.by ?? '?',
                        date: formatDateTime(scenario.verification.at),
                    },
                )
            }}
        </Badge>

        <div class="ml-auto flex items-center gap-1">
            <Button variant="outline" size="sm" as-child>
                <Link
                    :href="routes.scenarioList(params)"
                    data-test="all-scenarios"
                    ><List class="size-4" />{{
                        $t('scenarios.all', { count: scenarios.length })
                    }}</Link
                >
            </Button>
            <Button
                v-if="scenarios.length > 1"
                variant="outline"
                size="sm"
                as-child
            >
                <Link :href="compareUrl" data-test="compare"
                    ><Scale class="size-4" />{{ $t('scenarios.compare') }}</Link
                >
            </Button>
            <ScenarioMenu
                :params="params"
                :scenario="scenario"
                :can="can"
                :can-create="can.createScenario"
                :can-comment="can.comment"
                @comment="emit('comment')"
            />
        </div>
    </div>

    <p
        v-if="scenario.description"
        class="-mt-2 px-1 text-sm text-muted-foreground"
        data-test="scenario-description"
    >
        {{ scenario.description }}
    </p>
</template>

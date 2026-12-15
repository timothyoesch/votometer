<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import NativeSelect from '@/components/NativeSelect.vue';
import StanceBadge from '@/components/tally/StanceBadge.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useAffairRoutes } from '@/composables/useAffairRoutes';
import { getJson } from '@/lib/http';
import { calculateTally } from '@/lib/tally';
import type { MajorityRule, OurPosition } from '@/lib/tally';
import type { Member, ScenarioSummary, Stance, Tally } from '@/types';

const props = defineProps<{
    params: {
        workspace: string;
        affair: string;
        vote: string;
        scenario: string;
    };
    scenarioName: string;
    scenarios: ScenarioSummary[];
    members: Member[];
    tally: Tally;
    rule: MajorityRule;
    ourPosition: OurPosition;
}>();
const routes = useAffairRoutes();
const open = defineModel<boolean>('open', { default: false });

type Result = {
    scenario: { id: string; name: string };
    diff: { person_id: number; a: Stance; b: Stance }[];
    counts: Partial<Record<Stance, number>>;
};

const others = computed(() =>
    props.scenarios.filter((s) => s.id !== props.params.scenario),
);
const withId = ref<string>('');
const result = ref<Result | null>(null);
const error = ref<string | null>(null);

watch([open, () => others.value], () => {
    if (open.value && !withId.value && others.value.length)
        withId.value = others.value[0].id;
});
watch([withId, open], async () => {
    if (!open.value || !withId.value) return;
    error.value = null;
    try {
        result.value = await getJson<Result>(
            `${routes.compare(props.params)}?with=${withId.value}`,
        );
    } catch (e) {
        error.value = (e as Error).message;
    }
});

const byId = computed(() => new Map(props.members.map((m) => [m.id, m])));
// The other scenario's count (president as in this one: presence only matters for ties).
const otherTally = computed(() =>
    result.value
        ? calculateTally(
              result.value.counts,
              props.tally.president ? 'unknown' : null,
              props.tally.size,
              props.rule,
              props.ourPosition,
          )
        : null,
);
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[85vh] overflow-y-auto sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle>{{ $t('scenarios.compareTitle') }}</DialogTitle>
                <DialogDescription>{{
                    $t('scenarios.compareHelp')
                }}</DialogDescription>
            </DialogHeader>
            <div class="flex items-center gap-2 text-sm">
                <span class="font-medium">{{ scenarioName }}</span>
                <span>↔</span>
                <NativeSelect
                    v-model="withId"
                    class="w-auto"
                    :options="
                        Object.fromEntries(others.map((s) => [s.id, s.name]))
                    "
                    :aria-label="$t('scenarios.compareWith')"
                />
            </div>
            <p v-if="error" class="text-sm text-destructive">{{ error }}</p>
            <template v-else-if="result && otherTally">
                <p class="text-sm tabular-nums">
                    {{ scenarioName }}: {{ tally.expected.yes }} :
                    {{ tally.expected.no }} · {{ result.scenario.name }}:
                    {{ otherTally.expected.yes }} : {{ otherTally.expected.no }}
                </p>
                <p
                    v-if="result.diff.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    {{ $t('scenarios.noDifferences') }}
                </p>
                <table v-else class="w-full text-sm" data-test="compare-diff">
                    <thead class="text-left text-xs text-muted-foreground">
                        <tr>
                            <th class="p-1">
                                {{ $t('tally.list.columns.name') }}
                            </th>
                            <th class="p-1">{{ scenarioName }}</th>
                            <th class="p-1">{{ result.scenario.name }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in result.diff"
                            :key="row.person_id"
                            class="border-t"
                        >
                            <td class="p-1">
                                {{
                                    byId.get(row.person_id)?.name ??
                                    `#${row.person_id}`
                                }}
                                <span class="text-xs text-muted-foreground">{{
                                    byId.get(row.person_id)?.parlGroup
                                        ?.abbreviation
                                }}</span>
                            </td>
                            <td class="p-1">
                                <StanceBadge
                                    :stance="row.a"
                                    :our-position="ourPosition"
                                    size="sm"
                                />
                            </td>
                            <td class="p-1">
                                <StanceBadge
                                    :stance="row.b"
                                    :our-position="ourPosition"
                                    size="sm"
                                />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </template>
        </DialogContent>
    </Dialog>
</template>

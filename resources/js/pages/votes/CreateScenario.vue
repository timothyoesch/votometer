<script setup lang="ts">
import { Head, Link, setLayoutProps, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import TextArea from '@/components/TextArea.vue';
import ScenarioSourcePicker from '@/components/tally/ScenarioSourcePicker.vue';
import StanceBadge from '@/components/tally/StanceBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAffairRoutes } from '@/composables/useAffairRoutes';
import { STANCE_KEYS } from '@/composables/useStanceStyle';
import { t } from '@/i18n';
import { index as affairsIndex } from '@/routes/workspaces/affairs';
import type { ScenarioSourceItem, Stance, VoteItem } from '@/types';

const props = defineProps<{
    affair: { id: string; title: string; shortNumber: string | null };
    vote: VoteItem;
    sources: ScenarioSourceItem[];
    /** There are more than these: people have to search. */
    more: boolean;
    /** Scenario to start with, from the page the person came from. */
    from: string | null;
    memberCount: number;
    parlGroups: { id: number; abbreviation: string }[];
    stances: Record<Stance, string>;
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
        { title: t('scenarios.list.title'), href: routes.scenarioList(params) },
        { title: t('scenarios.new'), href: routes.createScenario(params) },
    ],
});

// --- What to start with ------------------------------------------------------
type Mode = 'copy' | 'lines' | 'empty';
const MODES: Mode[] = ['copy', 'lines', 'empty'];
const mode = ref<Mode>('copy');
const chosen = ref<ScenarioSourceItem | null>(
    props.sources.find((s) => s.type === 'scenario' && s.id === props.from) ??
        props.sources[0] ??
        null,
);

// --- Direction, only for another vote ------------------------------------------
const fromOtherVote = computed(
    () => chosen.value !== null && chosen.value.scope !== 'vote',
);
// null: nothing suggests a direction, so people have to choose one.
const swap = ref<boolean | null>(false);
watch(
    chosen,
    (source) =>
        (swap.value =
            source !== null && fromOtherVote.value ? source.swap : false),
    { immediate: true },
);
const undecided = computed(
    () => mode.value === 'copy' && fromOtherVote.value && swap.value === null,
);

// --- Preview -------------------------------------------------------------------
const OPPOSITE: Partial<Record<Stance, Stance>> = {
    yes: 'no',
    lean_yes: 'lean_no',
    lean_no: 'lean_yes',
    no: 'yes',
};
const preview = computed(() =>
    STANCE_KEYS.map((stance) => ({
        stance,
        count:
            chosen.value?.counts[
                swap.value ? (OPPOSITE[stance] ?? stance) : stance
            ] ?? 0,
    })).filter((row) => row.count > 0),
);
const covered = computed(
    () => props.memberCount - (chosen.value?.counts.unknown ?? 0),
);

// --- Save ------------------------------------------------------------------------
const lines = ref<Record<string, string>>({});
const form = useForm({ name: '', description: '' });
const errors = computed(() => form.errors as Record<string, string>);
const submit = () => {
    const source = mode.value === 'copy' ? chosen.value : null;
    const other = source !== null && source.scope !== 'vote';
    form.transform((data) => ({
        ...data,
        branch_from: source && !other ? source.id : null,
        from_scenario: other && source.type === 'scenario' ? source.id : null,
        from_result: other && source.type === 'result' ? source.id : null,
        swap: swap.value ?? false,
        group_lines: mode.value === 'lines' ? lines.value : {},
    })).post(routes.storeScenario(params));
};
const stanceOptions = computed(() => ({ '': '–', ...props.stances }));
</script>

<template>
    <Head :title="$t('scenarios.new')" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6">
        <Heading
            :title="$t('scenarios.new')"
            :description="`${vote.council} – ${vote.title}`"
        />

        <form class="space-y-6" @submit.prevent="submit">
            <div class="grid gap-2">
                <Label for="sc-name">{{ $t('scenarios.name') }}</Label>
                <Input
                    id="sc-name"
                    v-model="form.name"
                    required
                    maxlength="100"
                    :placeholder="$t('scenarios.namePlaceholder')"
                />
                <InputError :message="form.errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="sc-description"
                    >{{ $t('scenarios.description') }} ({{
                        $t('common.optional')
                    }})</Label
                >
                <TextArea
                    id="sc-description"
                    v-model="form.description"
                    rows="2"
                    class="min-h-16"
                    maxlength="500"
                    :placeholder="$t('scenarios.descriptionPlaceholder')"
                />
                <InputError :message="form.errors.description" />
            </div>

            <fieldset>
                <legend class="mb-2 text-sm font-medium">
                    {{ $t('scenarios.startWith') }}
                </legend>
                <div class="grid gap-2 sm:grid-cols-3">
                    <label
                        v-for="option in MODES"
                        :key="option"
                        class="flex cursor-pointer items-start gap-2 rounded-lg border p-3 text-sm has-[:checked]:border-foreground has-[:checked]:bg-muted/50"
                    >
                        <input
                            v-model="mode"
                            type="radio"
                            name="mode"
                            class="mt-0.5"
                            :value="option"
                            :data-test="`mode-${option}`"
                        />
                        <span>
                            <span class="block font-medium">{{
                                $t(`scenarios.create.modes.${option}.title`)
                            }}</span>
                            <span class="block text-xs text-muted-foreground">{{
                                $t(`scenarios.create.modes.${option}.help`)
                            }}</span>
                        </span>
                    </label>
                </div>
            </fieldset>

            <template v-if="mode === 'copy'">
                <fieldset class="space-y-2">
                    <legend class="mb-2 text-sm font-medium">
                        {{ $t('scenarios.create.source') }}
                    </legend>
                    <ScenarioSourcePicker
                        v-model="chosen"
                        :sources="sources"
                        :more="more"
                        :search-url="(q) => routes.scenarioSources(params, q)"
                    />
                    <InputError
                        :message="
                            errors.branch_from ??
                            errors.from_scenario ??
                            errors.from_result
                        "
                    />
                </fieldset>

                <fieldset v-if="fromOtherVote" data-test="direction">
                    <legend class="mb-2 text-sm font-medium">
                        {{ $t('scenarios.create.direction.label') }}
                    </legend>
                    <dl
                        v-if="chosen?.meaningYes || chosen?.meaningNo"
                        class="mb-3 text-sm text-muted-foreground"
                        data-test="source-meaning"
                    >
                        <div v-if="chosen.meaningYes">
                            <dt class="inline">
                                {{ $t('tally.stances.yes') }}:
                            </dt>
                            {{ ' ' }}
                            <dd class="inline">{{ chosen.meaningYes }}</dd>
                        </div>
                        <div v-if="chosen.meaningNo">
                            <dt class="inline">
                                {{ $t('tally.stances.no') }}:
                            </dt>
                            {{ ' ' }}
                            <dd class="inline">{{ chosen.meaningNo }}</dd>
                        </div>
                    </dl>
                    <div class="space-y-2 text-sm">
                        <label class="flex items-center gap-2"
                            ><input
                                v-model="swap"
                                type="radio"
                                name="swap"
                                :value="false"
                            />
                            {{ $t('scenarios.create.direction.same') }}</label
                        >
                        <label class="flex items-center gap-2"
                            ><input
                                v-model="swap"
                                type="radio"
                                name="swap"
                                :value="true"
                            />
                            {{ $t('scenarios.create.direction.swap') }}</label
                        >
                    </div>
                    <p class="mt-2 text-xs text-muted-foreground">
                        {{
                            $t(
                                chosen?.swap == null
                                    ? 'scenarios.create.direction.undecided'
                                    : chosen.swap
                                      ? 'scenarios.create.direction.positionsDiffer'
                                      : 'scenarios.create.direction.positionsMatch',
                            )
                        }}
                    </p>
                </fieldset>

                <section
                    v-if="chosen && !undecided"
                    class="space-y-2 rounded-lg bg-muted/50 p-3 text-sm"
                    data-test="source-preview"
                    aria-live="polite"
                >
                    <p>
                        {{
                            $t('scenarios.create.covered', {
                                covered,
                                total: memberCount,
                            })
                        }}
                    </p>
                    <ul class="flex flex-wrap gap-x-4 gap-y-1">
                        <li
                            v-for="row in preview"
                            :key="row.stance"
                            class="flex items-center gap-1 tabular-nums"
                        >
                            {{ row.count }}
                            <StanceBadge
                                :stance="row.stance"
                                :our-position="vote.ourPosition"
                                size="sm"
                            />
                        </li>
                    </ul>
                    <p class="text-xs text-muted-foreground">
                        {{
                            $t(
                                chosen.scope === 'vote'
                                    ? 'scenarios.create.copies.vote'
                                    : `scenarios.create.copies.${chosen.type}`,
                            )
                        }}
                    </p>
                </section>
            </template>

            <div v-else-if="mode === 'lines'" class="grid gap-3 sm:grid-cols-2">
                <div
                    v-for="group in parlGroups"
                    :key="group.id"
                    class="grid gap-1"
                >
                    <Label :for="`line-${group.id}`">{{
                        group.abbreviation
                    }}</Label>
                    <NativeSelect
                        :id="`line-${group.id}`"
                        v-model="lines[group.id]"
                        :options="stanceOptions"
                    />
                </div>
            </div>

            <div class="flex gap-2">
                <Button
                    type="submit"
                    :disabled="
                        form.processing ||
                        (mode === 'copy' && !chosen) ||
                        undecided
                    "
                    data-test="create-scenario"
                    >{{ $t('scenarios.create.submit') }}</Button
                >
                <Button variant="ghost" as-child
                    ><Link :href="routes.vote(params)">{{
                        $t('common.cancel')
                    }}</Link></Button
                >
            </div>
        </form>
    </div>
</template>

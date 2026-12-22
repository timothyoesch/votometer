<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Landmark, Lock, X } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/i18n';
import {
    destroy as destroyResultRoute,
    update as updateResultRoute,
} from '@/routes/workspaces/affairs/votes/committee-result';
import { update as updatePresiding } from '@/routes/workspaces/affairs/votes/presiding';
import {
    destroy as destroySubstitution,
    store as storeSubstitution,
} from '@/routes/workspaces/affairs/votes/substitutions';
import type {
    CommitteeResult,
    CommitteeRoster,
    Member,
    VoteItem,
} from '@/types';

/**
 * A Kommissions-Entscheid (D-106): who takes part, who stands in for whom,
 * who presides, and the official totals. Never individual votes.
 */
const props = defineProps<{
    params: { workspace: string; affair: string; vote: string };
    vote: VoteItem;
    roster: CommitteeRoster;
    members: Member[];
    result: CommitteeResult | null;
    canEnterResult: boolean;
}>();

const presiding = computed(
    () => props.members.find((m) => m.id === props.roster.presidingId) ?? null,
);
const options = computed(() => props.roster.options);
const reload = { preserveScroll: true };

// --- Präsidium ----------------------------------------------------------------
const presidingChoice = ref(
    props.roster.chosenPresidingId === null
        ? ''
        : String(props.roster.chosenPresidingId),
);
const presidingOptions = computed(() => [
    { value: '', label: t('committees.presidingDefault') },
    ...(options.value?.presiding ?? []),
]);
watch(presidingChoice, () =>
    router.put(
        updatePresiding(props.params).url,
        {
            presiding_person_id:
                presidingChoice.value === ''
                    ? null
                    : Number(presidingChoice.value),
        },
        reload,
    ),
);

// --- Vertretungen ---------------------------------------------------------------
const substitution = reactive({
    person: '',
    substitute: '',
    errors: {} as Record<string, string>,
});
const addSubstitution = () =>
    router.post(
        storeSubstitution(props.params).url,
        {
            person_id: Number(substitution.person),
            substitute_person_id: Number(substitution.substitute),
        },
        {
            ...reload,
            onError: (errors) => (substitution.errors = errors),
            onSuccess: () => {
                substitution.person = '';
                substitution.substitute = '';
                substitution.errors = {};
            },
        },
    );
const removeSubstitution = (personId: number) =>
    router.delete(destroySubstitution(props.params).url, {
        ...reload,
        data: { person_id: personId },
    });

// --- Resultat -------------------------------------------------------------------
const editing = ref(false);
const removeOpen = ref(false);
const form = reactive({
    yes: props.result?.yes ?? 0,
    no: props.result?.no ?? 0,
    abstain: props.result?.abstain ?? 0,
    outcome: props.result?.outcome ?? '',
    processing: false,
    errors: {} as Record<string, string>,
});
const tie = computed(() => Number(form.yes) === Number(form.no));
const saveResult = () =>
    router.put(
        updateResultRoute(props.params).url,
        {
            yes: Number(form.yes),
            no: Number(form.no),
            abstain: Number(form.abstain),
            outcome: tie.value ? form.outcome || null : null,
        },
        {
            ...reload,
            onStart: () => ((form.processing = true), (form.errors = {})),
            onFinish: () => (form.processing = false),
            onError: (errors) => (form.errors = errors),
            onSuccess: () => (editing.value = false),
        },
    );
const removeResult = () =>
    router.delete(destroyResultRoute(props.params).url, reload);

const resultText = (result: string) =>
    t(`tally.results.${result === 'tie' ? 'tie' : result}`);
</script>

<template>
    <section
        class="space-y-4 rounded-lg border p-4 text-sm"
        data-test="committee-panel"
    >
        <header class="flex flex-wrap items-center gap-2">
            <Landmark class="size-4 text-muted-foreground" />
            <h2 class="font-medium">
                {{ vote.committee?.name }}
            </h2>
            <span class="text-muted-foreground">
                ·
                {{
                    $t(
                        'committees.members',
                        { count: roster.size },
                        roster.size,
                    )
                }}
            </span>
        </header>

        <!-- Präsidium -->
        <div class="grid gap-1">
            <p data-test="presiding">
                {{ $t('committees.presiding') }}:
                <strong>{{
                    presiding?.name ?? $t('committees.noPresiding')
                }}</strong>
                <span class="text-muted-foreground">
                    – {{ $t('committees.presidingRule') }}</span
                >
            </p>
            <div
                v-if="roster.canManage && options"
                class="flex max-w-md items-end gap-2"
            >
                <div class="grid flex-1 gap-1">
                    <Label for="presiding" class="sr-only">{{
                        $t('committees.presiding')
                    }}</Label>
                    <NativeSelect
                        id="presiding"
                        v-model="presidingChoice"
                        :options="
                            Object.fromEntries(
                                presidingOptions.map((o) => [o.value, o.label]),
                            )
                        "
                        data-test="presiding-select"
                    />
                </div>
            </div>
        </div>

        <!-- Vertretungen -->
        <div class="grid gap-2">
            <h3 class="font-medium">{{ $t('committees.substitutions') }}</h3>
            <ul
                v-if="roster.substitutions.length"
                class="divide-y rounded-md border"
                data-test="substitutions"
            >
                <li
                    v-for="s in roster.substitutions"
                    :key="s.id"
                    class="flex items-center gap-2 px-3 py-2"
                >
                    <span class="flex-1">{{
                        $t('committees.substitutedBy', {
                            person: s.person.name,
                            substitute: s.substitute.name,
                        })
                    }}</span>
                    <Button
                        v-if="roster.canManage"
                        variant="ghost"
                        size="icon"
                        :aria-label="$t('committees.removeSubstitution')"
                        :title="$t('committees.removeSubstitution')"
                        @click="removeSubstitution(s.person.id)"
                    >
                        <X class="size-4" />
                    </Button>
                </li>
            </ul>
            <p
                v-else-if="roster.allowsSubstitutes"
                class="text-muted-foreground"
            >
                {{ $t('committees.noSubstitutions') }}
            </p>
            <p
                v-if="!roster.allowsSubstitutes"
                class="text-muted-foreground"
                data-test="no-substitutes"
            >
                {{ $t('committees.substitutesNotAllowed') }}
            </p>
            <form
                v-else-if="roster.canManage && options"
                class="grid gap-2 sm:grid-cols-[1fr_1fr_auto] sm:items-end"
                data-test="substitution-form"
                @submit.prevent="addSubstitution"
            >
                <div class="grid gap-1">
                    <Label for="absent">{{ $t('committees.absent') }}</Label>
                    <SearchableSelect
                        id="absent"
                        v-model="substitution.person"
                        :options="options.absent"
                    />
                    <InputError :message="substitution.errors.person_id" />
                </div>
                <div class="grid gap-1">
                    <Label for="substitute">{{
                        $t('committees.substitute')
                    }}</Label>
                    <SearchableSelect
                        id="substitute"
                        v-model="substitution.substitute"
                        :options="options.substitutes"
                    />
                    <InputError
                        :message="substitution.errors.substitute_person_id"
                    />
                </div>
                <Button
                    type="submit"
                    variant="outline"
                    :disabled="!substitution.person || !substitution.substitute"
                    >{{ $t('committees.addSubstitution') }}</Button
                >
            </form>
            <p
                v-if="!roster.canManage && result"
                class="text-xs text-muted-foreground"
            >
                {{ $t('committees.fixedWithResult') }}
            </p>
        </div>

        <!-- Resultat: nur die offiziellen Zahlen (D-090 Regel 3) -->
        <div class="grid gap-2 border-t pt-4" data-test="committee-result">
            <h3 class="font-medium">{{ $t('committees.result') }}</h3>
            <template v-if="result && !editing">
                <p
                    class="text-base font-medium"
                    :class="
                        result.forUs
                            ? 'text-emerald-700 dark:text-emerald-400'
                            : 'text-rose-700 dark:text-rose-400'
                    "
                    data-test="committee-result-totals"
                >
                    {{
                        $t('committees.totals', {
                            yes: result.yes,
                            no: result.no,
                            abstain: result.abstain,
                        })
                    }}
                    → {{ resultText(result.outcome) }}
                </p>
                <p class="text-muted-foreground" data-test="committee-expected">
                    {{
                        $t('committees.expected', {
                            yes: result.expected.yes,
                            no: result.expected.no,
                            result: resultText(result.expected.result),
                        })
                    }}
                </p>
                <div v-if="canEnterResult" class="flex gap-2">
                    <Button variant="outline" size="sm" @click="editing = true">
                        {{ $t('common.edit') }}
                    </Button>
                    <Button
                        variant="ghost"
                        size="sm"
                        @click="removeOpen = true"
                        >{{ $t('committees.removeResult') }}</Button
                    >
                </div>
            </template>
            <p v-else-if="!canEnterResult" class="text-muted-foreground">
                {{ $t('committees.noResult') }}
            </p>
            <template v-else>
                <p
                    class="flex items-center gap-1 text-xs text-muted-foreground"
                >
                    <Lock class="size-3" aria-hidden="true" />
                    {{ $t('committees.resultHelp') }}
                </p>
                <Button
                    v-if="!editing && !result"
                    variant="outline"
                    size="sm"
                    class="justify-self-start"
                    data-test="enter-committee-result"
                    @click="editing = true"
                >
                    {{ $t('committees.enterResult') }}
                </Button>
                <form
                    v-if="editing"
                    class="grid max-w-md gap-3"
                    data-test="committee-result-form"
                    @submit.prevent="saveResult"
                >
                    <div class="grid grid-cols-3 gap-2">
                        <div class="grid gap-1">
                            <Label for="c-yes">{{
                                $t('tally.stances.yes')
                            }}</Label>
                            <Input
                                id="c-yes"
                                v-model.number="form.yes"
                                type="number"
                                min="0"
                                :max="roster.size"
                            />
                        </div>
                        <div class="grid gap-1">
                            <Label for="c-no">{{
                                $t('tally.stances.no')
                            }}</Label>
                            <Input
                                id="c-no"
                                v-model.number="form.no"
                                type="number"
                                min="0"
                                :max="roster.size"
                            />
                        </div>
                        <div class="grid gap-1">
                            <Label for="c-abstain">{{
                                $t('tally.stances.abstain')
                            }}</Label>
                            <Input
                                id="c-abstain"
                                v-model.number="form.abstain"
                                type="number"
                                min="0"
                                :max="roster.size"
                            />
                        </div>
                    </div>
                    <InputError
                        :message="
                            form.errors.yes ??
                            form.errors.no ??
                            form.errors.abstain
                        "
                    />
                    <fieldset
                        v-if="tie"
                        class="grid gap-1"
                        data-test="committee-outcome"
                    >
                        <legend class="text-sm">
                            {{ $t('committees.tieOutcome') }}
                        </legend>
                        <div class="flex gap-4">
                            <label class="flex items-center gap-2">
                                <input
                                    v-model="form.outcome"
                                    type="radio"
                                    value="accepted"
                                />
                                {{ $t('tally.results.accepted') }}
                            </label>
                            <label class="flex items-center gap-2">
                                <input
                                    v-model="form.outcome"
                                    type="radio"
                                    value="rejected"
                                />
                                {{ $t('tally.results.rejected') }}
                            </label>
                        </div>
                        <InputError :message="form.errors.outcome" />
                    </fieldset>
                    <div class="flex gap-2">
                        <Button type="submit" :disabled="form.processing">{{
                            $t('committees.saveResult')
                        }}</Button>
                        <Button
                            type="button"
                            variant="ghost"
                            @click="editing = false"
                            >{{ $t('common.cancel') }}</Button
                        >
                    </div>
                </form>
            </template>
        </div>

        <ConfirmDialog
            v-model:open="removeOpen"
            :title="$t('committees.removeResultTitle')"
            :description="$t('committees.removeResultDescription')"
            :confirm-label="$t('committees.removeResult')"
            @confirm="removeResult"
        />
    </section>
</template>

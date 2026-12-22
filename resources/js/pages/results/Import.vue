<script setup lang="ts">
import { Head, Link, setLayoutProps, useForm, usePage } from '@inertiajs/vue3';
import { CircleCheck, Info } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import CandidateDetails from '@/components/results/CandidateDetails.vue';
import CandidateList from '@/components/results/CandidateList.vue';
import ReferenceField from '@/components/results/ReferenceField.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/i18n';
import { show as showResult } from '@/routes/workspaces/affairs/results';
import { create, index, lookup, store } from '@/routes/workspaces/results';
import type { ImportCandidate, ResultCandidate } from '@/types';

/**
 * «Resultat importieren» (D-095): a result from the Amtliches Bulletin,
 * whether the workspace tracks its affair or not. A new affair is imported
 * with it, in one step.
 */
defineProps<{
    options: {
        councils: Record<string, string>;
        majorityRules: Record<string, string>;
    };
}>();

const page = usePage();
const slug = page.props.currentWorkspace?.slug ?? '';

setLayoutProps({
    breadcrumbs: [
        { title: t('nav.results'), href: index(slug) },
        { title: t('results.import.title'), href: create(slug) },
    ],
});

const field = ref<InstanceType<typeof ReferenceField> | null>(null);
const found = ref<ImportCandidate[]>([]);
const chosen = ref<ImportCandidate | null>(null);

// Links to a record PDF carry no affair number; the Council of States can
// only be searched with it.
const needsNumber = ref(false);
const shortNumber = ref('');
const extra = computed(() => ({
    short_number: needsNumber.value ? shortNumber.value.trim() : null,
}));

const onFound = (list: ResultCandidate[]) => {
    found.value = list as ImportCandidate[];
    chosen.value = list.length === 1 ? (list[0] as ImportCandidate) : null;
};
const onMistake = (reason: string | null) => {
    if (reason === 'affair_needed') needsNumber.value = true;
};
const searchWithNumber = () => field.value?.search();

const form = useForm({ title: '', majority_rule: 'simple' });
const errors = computed(() => form.errors as Record<string, string>);
watch(chosen, (c) => {
    form.clearErrors();
    form.title = c?.title ?? '';
    form.majority_rule = c?.majorityRule ?? 'simple';
});

const blocked = computed(
    () =>
        !chosen.value || chosen.value.affair.manual || !!chosen.value.resultId,
);

const submit = () => {
    const c = chosen.value;
    if (!c || blocked.value) return;
    form.transform((data) => ({
        ...data,
        short_number: c.affair.shortNumber,
        council: c.council,
        source_id: c.sourceId,
    })).post(store(slug).url, { preserveScroll: true });
};
</script>

<template>
    <Head :title="$t('results.import.title')" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6">
        <Heading
            :title="$t('results.import.title')"
            :description="$t('results.import.description')"
        />

        <form class="space-y-6" @submit.prevent="submit">
            <ReferenceField
                ref="field"
                :params="{ workspace: slug }"
                :lookup-url="lookup(slug).url"
                :extra="extra"
                @found="onFound"
                @mistake="onMistake"
            />

            <div
                v-if="needsNumber"
                class="grid gap-2"
                data-test="affair-number-field"
            >
                <Label for="affair-number">{{
                    $t('results.import.affairNumber')
                }}</Label>
                <div class="flex flex-col gap-2 sm:flex-row">
                    <Input
                        id="affair-number"
                        v-model="shortNumber"
                        class="sm:w-40"
                        inputmode="decimal"
                        placeholder="25.059"
                        data-test="affair-number"
                        @keydown.enter.prevent="searchWithNumber"
                    />
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="!shortNumber.trim()"
                        data-test="search-with-number"
                        @click="searchWithNumber"
                        >{{ $t('common.search') }}</Button
                    >
                </div>
            </div>

            <section
                v-if="found.length === 1"
                class="space-y-2 rounded-lg border border-emerald-500/50 bg-emerald-50/50 p-4 text-sm dark:bg-emerald-950/20"
                data-test="found"
                aria-live="polite"
            >
                <p
                    class="flex items-center gap-1.5 font-medium text-emerald-700 dark:text-emerald-400"
                >
                    <CircleCheck class="size-4" />
                    {{ $t('results.create.found') }}
                </p>
                <CandidateDetails :candidate="found[0]" show-council />
            </section>
            <fieldset v-else-if="found.length > 1" class="space-y-2">
                <legend class="mb-2 text-sm font-medium">
                    {{ $t('results.import.several') }}
                </legend>
                <CandidateList
                    v-model="chosen"
                    :candidates="found"
                    show-council
                />
            </fieldset>

            <template v-if="chosen">
                <div class="space-y-1 text-sm" data-test="chosen-affair">
                    <p>
                        <span class="text-muted-foreground"
                            >{{ $t('results.import.affair') }}:</span
                        >
                        <span class="ml-1 font-mono">{{
                            chosen.affair.shortNumber
                        }}</span>
                        {{ chosen.affair.title }}
                    </p>
                    <p
                        v-if="chosen.affair.manual"
                        class="text-destructive"
                        role="alert"
                        data-test="manual-affair"
                    >
                        {{
                            $t('results.import.manual', {
                                number: chosen.affair.shortNumber,
                            })
                        }}
                    </p>
                    <p
                        v-else-if="chosen.resultId && chosen.affair.id"
                        role="status"
                        data-test="already-added"
                    >
                        {{ $t('results.create.addedLink') }}
                        <Link
                            class="font-medium underline underline-offset-4"
                            :href="
                                showResult({
                                    workspace: slug,
                                    affair: chosen.affair.id,
                                    result: chosen.resultId,
                                })
                            "
                            >{{ $t('results.open') }}</Link
                        >
                    </p>
                    <p
                        v-else-if="!chosen.affair.id"
                        class="flex items-start gap-1.5 rounded-lg border p-3"
                        data-test="affair-imported-too"
                    >
                        <Info class="mt-0.5 size-4 shrink-0" />
                        {{
                            $t('results.import.affairToo', {
                                number: chosen.affair.shortNumber,
                            })
                        }}
                    </p>
                </div>

                <template v-if="!blocked">
                    <div class="grid gap-2">
                        <Label for="result-title">{{
                            $t('results.create.name')
                        }}</Label>
                        <Input
                            id="result-title"
                            v-model="form.title"
                            required
                            maxlength="255"
                        />
                        <InputError :message="form.errors.title" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="result-majority">{{
                            $t('results.create.majorityRule')
                        }}</Label>
                        <NativeSelect
                            id="result-majority"
                            v-model="form.majority_rule"
                            :options="options.majorityRules"
                        />
                        <p class="text-xs text-muted-foreground">
                            {{
                                chosen.majorityRule === 'absolute_members'
                                    ? $t('results.create.suggested')
                                    : $t('results.create.majorityRuleHelp')
                            }}
                        </p>
                        <InputError :message="form.errors.majority_rule" />
                    </div>
                </template>
            </template>

            <InputError
                :message="
                    errors.source_id ?? errors.short_number ?? errors.council
                "
            />

            <div class="flex items-center gap-2">
                <Button
                    type="submit"
                    :disabled="form.processing || blocked"
                    data-test="import-result-submit"
                >
                    <Spinner v-if="form.processing" />
                    {{
                        $t(
                            form.processing
                                ? 'results.create.submitting'
                                : 'results.import.submit',
                        )
                    }}
                </Button>
                <Button variant="ghost" as-child
                    ><Link :href="index(slug)">{{
                        $t('common.cancel')
                    }}</Link></Button
                >
            </div>
        </form>
    </div>
</template>

<script setup lang="ts">
import { Head, Link, setLayoutProps, useForm, usePage } from '@inertiajs/vue3';
import { ChevronRight, CircleCheck } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import CandidateDetails from '@/components/results/CandidateDetails.vue';
import CandidateList from '@/components/results/CandidateList.vue';
import ReferenceField from '@/components/results/ReferenceField.vue';
import SourceSpinner from '@/components/results/SourceSpinner.vue';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useAffairRoutes } from '@/composables/useAffairRoutes';
import { t } from '@/i18n';
import { getJson } from '@/lib/http';
import { sourceError } from '@/lib/results';
import { index as affairsIndex } from '@/routes/workspaces/affairs';
import { candidates, create, store } from '@/routes/workspaces/affairs/results';
import type { ResultCandidate, VoteItem } from '@/types';

/**
 * Add an official result to the affair (D-082): by what people copy from the
 * Amtliches Bulletin, or from a list that is only loaded on demand.
 */
const props = defineProps<{
    affair: { id: string; title: string; shortNumber: string | null };
    /** Link it to this vote right away. */
    vote: VoteItem | null;
    reference: string | null;
    options: {
        councils: Record<string, string>;
        majorityRules: Record<string, string>;
    };
}>();

const page = usePage();
const routes = useAffairRoutes();
const slug = page.props.currentWorkspace?.slug ?? '';
const params = { workspace: slug, affair: props.affair.id };
const back = props.vote
    ? routes.vote({ ...params, vote: props.vote.id })
    : routes.affair(params);

setLayoutProps({
    breadcrumbs: [
        { title: t('nav.affairs'), href: affairsIndex(slug) },
        {
            title: props.affair.shortNumber ?? props.affair.title,
            href: routes.affair(params),
        },
        ...(props.vote
            ? [
                  {
                      title: `${props.vote.council} – ${props.vote.title}`,
                      href: back,
                  },
              ]
            : []),
        { title: t('results.create.title'), href: create(params) },
    ],
});

const chosen = ref<ResultCandidate | null>(null);

// --- By reference -------------------------------------------------------------
const found = ref<ResultCandidate[]>([]);
const onFound = (list: ResultCandidate[]) => {
    found.value = list;
    chosen.value = list.length === 1 ? list[0] : null;
    if (list.length > 0) listOpen.value = false;
};

// --- From the list ------------------------------------------------------------
const listOpen = ref(false);
const council = ref<string>(props.vote?.council ?? 'NR');
const list = ref<ResultCandidate[] | null>(null);
const loading = ref(false);
const listError = ref<string | null>(null);
let request = 0;

const resetList = () => {
    request++;
    loading.value = false;
    listError.value = null;
    if (chosen.value && list.value?.includes(chosen.value)) chosen.value = null;
    list.value = null;
};
watch(council, resetList);

const loadList = async () => {
    resetList();
    const mine = request;
    loading.value = true;
    try {
        const query = {
            council: council.value,
            ...(props.vote ? { vote: props.vote.id } : {}),
        };
        const response = await getJson<{ candidates: ResultCandidate[] }>(
            candidates(params, { query }).url,
        );
        if (mine === request) list.value = response.candidates;
    } catch (error) {
        if (mine === request) listError.value = sourceError(error);
    } finally {
        if (mine === request) loading.value = false;
    }
};

// --- Add ----------------------------------------------------------------------
const form = useForm({ title: '', majority_rule: 'simple' });
const errors = computed(() => form.errors as Record<string, string>);
watch(chosen, (c) => {
    form.clearErrors();
    form.title = c?.title ?? '';
    form.majority_rule = c?.majorityRule ?? 'simple';
});

const wrongCouncil = computed(
    () =>
        props.vote !== null &&
        chosen.value !== null &&
        chosen.value.council !== props.vote.council,
);
// Adding it again makes no sense; linking it to the vote does.
const onlyAdded = computed(
    () => props.vote === null && chosen.value?.resultId != null,
);

const submit = () => {
    const c = chosen.value;
    if (!c || wrongCouncil.value || onlyAdded.value) return;
    form.transform((data) => ({
        ...data,
        council: c.council,
        source_id: c.sourceId,
        vote_id: props.vote?.id ?? null,
    })).post(store(params).url, { preserveScroll: true });
};
</script>

<template>
    <Head :title="$t('results.create.title')" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6">
        <Heading
            :title="$t('results.create.title')"
            :description="
                vote
                    ? $t('results.create.forVote', {
                          vote: `${vote.council} – ${vote.title}`,
                      })
                    : [affair.shortNumber, affair.title]
                          .filter(Boolean)
                          .join(' ')
            "
        />

        <form class="space-y-6" @submit.prevent="submit">
            <ReferenceField
                :params="params"
                :initial="reference"
                @found="onFound"
            />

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
                    {{ $t('results.create.several') }}
                </legend>
                <CandidateList
                    v-model="chosen"
                    :candidates="found"
                    show-council
                />
            </fieldset>

            <Collapsible v-model:open="listOpen" class="space-y-4">
                <CollapsibleTrigger
                    class="flex items-center gap-1.5 text-sm font-medium"
                    data-test="open-list"
                >
                    <ChevronRight
                        class="size-4 transition-transform"
                        :class="{ 'rotate-90': listOpen }"
                    />
                    {{ $t('results.create.noReference') }}
                </CollapsibleTrigger>
                <CollapsibleContent class="space-y-3">
                    <div class="flex flex-wrap items-end gap-2">
                        <div v-if="!vote" class="grid w-48 gap-2">
                            <Label for="result-council">{{
                                $t('results.create.council')
                            }}</Label>
                            <NativeSelect
                                id="result-council"
                                v-model="council"
                                :options="options.councils"
                            />
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="loading"
                            data-test="load-list"
                            @click="loadList"
                            >{{ $t('results.create.load') }}</Button
                        >
                    </div>
                    <SourceSpinner
                        v-if="loading"
                        :label="$t('results.create.loading')"
                    />
                    <p
                        v-else-if="listError"
                        class="text-sm text-destructive"
                        role="alert"
                    >
                        {{ listError }}
                    </p>
                    <p
                        v-else-if="list?.length === 0"
                        class="text-sm"
                        data-test="no-results"
                    >
                        {{ $t('results.create.none') }}
                    </p>
                    <CandidateList
                        v-else-if="list"
                        v-model="chosen"
                        :candidates="list"
                    />
                    <p
                        v-if="list && council === 'SR'"
                        class="text-xs text-muted-foreground"
                    >
                        {{ $t('results.create.srDelay') }}
                    </p>
                </CollapsibleContent>
            </Collapsible>

            <template v-if="chosen">
                <p
                    v-if="wrongCouncil && vote"
                    class="rounded-lg border border-amber-400 p-3 text-sm"
                    role="alert"
                    data-test="wrong-council"
                >
                    {{
                        $t('results.create.wrongCouncil', {
                            found: options.councils[chosen.council],
                            expected: options.councils[vote.council],
                        })
                    }}
                </p>
                <p
                    v-else-if="onlyAdded"
                    class="rounded-lg border p-3 text-sm"
                    role="status"
                    data-test="already-added"
                >
                    {{ $t('results.create.addedLink') }}
                    <Link
                        class="font-medium underline underline-offset-4"
                        :href="
                            routes.result({
                                ...params,
                                result: chosen.resultId ?? '',
                            })
                        "
                        >{{ $t('results.open') }}</Link
                    >
                </p>
                <!-- Added before: its title and majority rule stay. -->
                <template v-else-if="!chosen.resultId">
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
                        <p
                            v-if="
                                vote && form.majority_rule !== vote.majorityRule
                            "
                            class="text-xs text-amber-700 dark:text-amber-400"
                            data-test="other-rule"
                        >
                            {{
                                $t('results.assign.rule', {
                                    rule: vote.majorityRuleLabel,
                                })
                            }}
                        </p>
                        <InputError :message="form.errors.majority_rule" />
                    </div>
                </template>
                <p
                    v-if="vote && !wrongCouncil"
                    class="text-sm text-muted-foreground"
                >
                    {{ $t('results.assign.freezes') }}
                </p>
            </template>

            <InputError
                :message="errors.source_id ?? errors.vote_id ?? errors.council"
            />

            <div class="flex items-center gap-2">
                <Button
                    type="submit"
                    :disabled="
                        form.processing || !chosen || wrongCouncil || onlyAdded
                    "
                    data-test="add-result"
                >
                    <Spinner v-if="form.processing" />
                    {{
                        $t(
                            form.processing
                                ? 'results.create.submitting'
                                : vote
                                  ? 'results.create.submitLink'
                                  : 'results.create.submit',
                        )
                    }}
                </Button>
                <Button variant="ghost" as-child
                    ><Link :href="back">{{ $t('common.cancel') }}</Link></Button
                >
            </div>
        </form>
    </div>
</template>

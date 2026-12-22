<script setup lang="ts">
import { Head, setLayoutProps, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import RichTextEditor from '@/components/comments/RichTextEditor.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import TextArea from '@/components/TextArea.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import CommitteeLock from '@/components/tally/CommitteeLock.vue';
import { t } from '@/i18n';
import { index, show } from '@/routes/workspaces/affairs';
import { store, update } from '@/routes/workspaces/affairs/votes';
import type { SearchableOption } from '@/lib/search';
import type { VoteItem, VoteStatus, VoteType } from '@/types';

const props = defineProps<{
    affair: { id: string; title: string; shortNumber: string | null };
    vote: VoteItem | null;
    options: {
        councils: Record<string, string>;
        types: Record<VoteType, string>;
        /** Allowed statuses per type, in order (D-101). */
        statuses: Record<VoteType, Partial<Record<VoteStatus, string>>>;
        /** Today's members per council, for the author of an Antrag. */
        authors: Record<string, SearchableOption[]>;
        kinds: Record<string, string>;
        positions: Record<string, string>;
        majorityRules: Record<string, string>;
        bills: { id: number; label: string }[];
        /** Kommissionen of the user's Kreise, for a new Entscheid (D-103). */
        committees: (SearchableOption & {
            council: string;
            circles: string[];
        })[];
    };
}>();

const page = usePage();
const slug = computed(() => page.props.currentWorkspace?.slug ?? '');
const params = computed(() => ({
    workspace: slug.value,
    affair: props.affair.id,
}));
// With an official result, only title, description and the Antrag's details can change.
const frozen = computed(() => props.vote?.result != null);
const title = computed(() =>
    props.vote ? t('votes.form.editTitle') : t('votes.form.createTitle'),
);

setLayoutProps({
    breadcrumbs: [
        { title: t('nav.affairs'), href: index(slug.value) },
        {
            title: props.affair.shortNumber ?? props.affair.title,
            href: show(params.value),
        },
        { title: title.value, href: show(params.value) },
    ],
});

const form = useForm({
    // Who decides is fixed once the Entscheid exists (D-103).
    decider: (props.vote?.committee ? 'committee' : 'council') as
        | 'council'
        | 'committee',
    committee_id: props.vote?.committee ? String(props.vote.committee.id) : '',
    council: props.vote?.council ?? 'NR',
    type: (props.vote?.type ?? 'abstimmung') as VoteType,
    status: (props.vote?.status ?? 'geplant') as VoteStatus,
    author_person_id: props.vote?.author ? String(props.vote.author.id) : '',
    submitted_on: props.vote?.submittedOn ?? '',
    // Only a key for its errors: the editor's JSON is read on submit.
    text: '',
    title: props.vote?.title ?? '',
    description: props.vote?.description ?? '',
    kind: props.vote?.kind ?? 'gesamt',
    official_bill_id: props.vote?.officialBillId
        ? String(props.vote.officialBillId)
        : '',
    planned_date: props.vote?.plannedDate ?? '',
    roster_date: props.vote?.rosterDate ?? '',
    our_position: props.vote?.ourPosition ?? 'yes',
    majority_rule: props.vote?.majorityRule ?? 'simple',
});

const isAntrag = computed(() => form.type === 'antrag');
const canChooseDecider = computed(
    () => !props.vote && props.options.committees.length > 0,
);
const byCommittee = computed(() => form.decider === 'committee');
watch(byCommittee, (committee) => {
    if (committee) form.majority_rule = 'simple';
});
const chosenCommittee = computed(() =>
    props.options.committees.find((c) => c.value === form.committee_id),
);
const committeeOptions = computed(() => [
    { value: '', label: t('votes.form.chooseCommittee') },
    ...props.options.committees,
]);
// The council is the Kommission's.
watch(chosenCommittee, (committee) => {
    if (committee) form.council = committee.council as 'NR' | 'SR';
});
// Minderheitsanträge and Schlussabstimmungen only exist in a council.
const COUNCIL_ONLY_KINDS = ['minderheit', 'schluss'];
const kindOptions = computed(() =>
    byCommittee.value
        ? Object.fromEntries(
              Object.entries(props.options.kinds).filter(
                  ([kind]) => !COUNCIL_ONLY_KINDS.includes(kind),
              ),
          )
        : props.options.kinds,
);
watch(byCommittee, (committee) => {
    if (committee && COUNCIL_ONLY_KINDS.includes(form.kind))
        form.kind = 'gesamt';
});
const statusOptions = computed(() => props.options.statuses[form.type]);
// A status the new type does not have falls back to «Geplant».
watch(
    () => form.type,
    () => {
        if (!(form.status in statusOptions.value)) form.status = 'geplant';
    },
);
const authorOptions = computed(() => [
    { value: '', label: t('votes.form.noAuthor') },
    ...(props.options.authors[form.council] ?? []),
]);
watch(
    () => form.council,
    () => {
        if (!authorOptions.value.some((o) => o.value === form.author_person_id))
            form.author_person_id = '';
    },
);
const textEditor = ref<InstanceType<typeof RichTextEditor> | null>(null);

// An array keeps the server's order (numeric keys would be sorted).
const billOptions = computed(() => [
    { value: '', label: t('votes.form.noBill') },
    ...props.options.bills.map((bill) => ({
        value: String(bill.id),
        label: bill.label,
    })),
]);

const submit = () => {
    const antrag = isAntrag.value;
    form.transform((data) => ({
        ...data,
        author_person_id:
            antrag && data.author_person_id !== ''
                ? Number(data.author_person_id)
                : null,
        submitted_on: (antrag && data.submitted_on) || null,
        text:
            antrag && textEditor.value && !textEditor.value.isEmpty()
                ? textEditor.value.json()
                : null,
        official_bill_id:
            data.official_bill_id === '' ? null : Number(data.official_bill_id),
        planned_date: data.planned_date || null,
        roster_date: data.roster_date || null,
        committee_id:
            data.decider === 'committee' && data.committee_id !== ''
                ? Number(data.committee_id)
                : null,
    }));

    if (props.vote) {
        form.patch(update({ ...params.value, vote: props.vote.id }).url);
    } else {
        form.post(store(params.value).url);
    }
};
</script>

<template>
    <Head :title="title" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6">
        <Heading
            :title="title"
            :description="
                affair.shortNumber
                    ? `${affair.shortNumber} ${affair.title}`
                    : affair.title
            "
        />

        <p
            v-if="frozen"
            class="rounded-lg border bg-muted/50 p-3 text-sm"
            data-test="vote-frozen"
        >
            {{ $t('votes.form.frozenHelp') }}
        </p>

        <form class="space-y-6" @submit.prevent="submit">
            <div class="grid gap-4 sm:grid-cols-2">
                <fieldset class="grid gap-2" :disabled="frozen">
                    <legend class="mb-1 text-sm font-medium">
                        {{ $t('votes.form.type') }}
                    </legend>
                    <div class="flex gap-6">
                        <label
                            v-for="(label, value) in options.types"
                            :key="value"
                            class="flex items-center gap-2 text-sm"
                        >
                            <input
                                v-model="form.type"
                                type="radio"
                                class="disabled:opacity-50"
                                :value="value"
                                :data-test="`type-${value}`"
                            />
                            {{ label }}
                        </label>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        {{ $t('votes.form.typeHelp') }}
                    </p>
                    <InputError :message="form.errors.type" />
                </fieldset>
                <div class="grid content-start gap-2">
                    <Label for="status">{{ $t('votes.form.status') }}</Label>
                    <NativeSelect
                        id="status"
                        v-model="form.status"
                        :disabled="frozen"
                        :options="statusOptions"
                    />
                    <InputError :message="form.errors.status" />
                </div>
            </div>

            <fieldset
                v-if="canChooseDecider"
                class="grid gap-2"
                data-test="decider"
            >
                <legend class="mb-1 text-sm font-medium">
                    {{ $t('votes.form.decider') }}
                </legend>
                <div class="flex gap-6">
                    <label class="flex items-center gap-2 text-sm">
                        <input
                            v-model="form.decider"
                            type="radio"
                            value="council"
                            data-test="decider-council"
                        />
                        {{ $t('votes.form.deciderCouncil') }}
                    </label>
                    <label class="flex items-center gap-2 text-sm">
                        <input
                            v-model="form.decider"
                            type="radio"
                            value="committee"
                            data-test="decider-committee"
                        />
                        {{ $t('votes.form.deciderCommittee') }}
                    </label>
                </div>
                <div v-if="byCommittee" class="grid gap-2">
                    <Label for="committee">{{
                        $t('votes.form.committee')
                    }}</Label>
                    <SearchableSelect
                        id="committee"
                        v-model="form.committee_id"
                        :options="committeeOptions"
                        data-test="committee-select"
                    />
                    <InputError :message="form.errors.committee_id" />
                    <p class="text-xs text-muted-foreground">
                        <CommitteeLock
                            v-if="chosenCommittee"
                            :circles="chosenCommittee.circles"
                        />
                        {{ $t('votes.form.committeeHelp') }}
                    </p>
                </div>
            </fieldset>
            <p
                v-else-if="vote?.committee"
                class="flex flex-wrap items-center gap-2 text-sm"
                data-test="decider-fixed"
            >
                {{
                    $t('votes.form.decidedBy', {
                        committee: vote.committee.abbreviation,
                    })
                }}
                <CommitteeLock :circles="vote.committee.circles" />
            </p>

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="council">{{ $t('votes.form.council') }}</Label>
                    <NativeSelect
                        id="council"
                        v-model="form.council"
                        :disabled="frozen || byCommittee"
                        :options="options.councils"
                    />
                    <InputError :message="form.errors.council" />
                </div>
                <div class="grid gap-2">
                    <Label for="kind">{{ $t('votes.form.kind') }}</Label>
                    <NativeSelect
                        id="kind"
                        v-model="form.kind"
                        :disabled="frozen"
                        :options="kindOptions"
                    />
                    <InputError :message="form.errors.kind" />
                </div>
            </div>

            <div class="grid gap-2">
                <Label for="title">{{ $t('votes.form.title') }}</Label>
                <Input
                    id="title"
                    v-model="form.title"
                    required
                    maxlength="255"
                    :placeholder="$t('votes.form.titlePlaceholder')"
                />
                <InputError :message="form.errors.title" />
            </div>

            <div class="grid gap-2">
                <Label for="description">{{
                    $t('votes.form.description')
                }}</Label>
                <TextArea
                    id="description"
                    v-model="form.description"
                    maxlength="5000"
                    rows="3"
                />
                <InputError :message="form.errors.description" />
            </div>

            <fieldset
                v-if="isAntrag"
                class="space-y-4 rounded-lg border p-4"
                data-test="antrag-fields"
            >
                <legend class="px-1 text-sm font-medium">
                    {{ $t('votes.form.antrag') }}
                </legend>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="author">{{
                            $t('votes.form.author')
                        }}</Label>
                        <SearchableSelect
                            id="author"
                            v-model="form.author_person_id"
                            :options="authorOptions"
                        />
                        <InputError :message="form.errors.author_person_id" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="submitted_on">{{
                            $t('votes.form.submittedOn')
                        }}</Label>
                        <Input
                            id="submitted_on"
                            v-model="form.submitted_on"
                            type="date"
                        />
                        <InputError :message="form.errors.submitted_on" />
                    </div>
                </div>
                <div class="grid gap-2">
                    <Label>{{ $t('votes.form.text') }}</Label>
                    <RichTextEditor
                        ref="textEditor"
                        :mentionable="[]"
                        :initial="vote?.textJson ?? null"
                        :placeholder="$t('votes.form.textPlaceholder')"
                    />
                    <InputError :message="form.errors.text" />
                </div>
            </fieldset>

            <div v-if="options.bills.length" class="grid gap-2">
                <Label for="bill">{{ $t('votes.form.bill') }}</Label>
                <SearchableSelect
                    id="bill"
                    v-model="form.official_bill_id"
                    :disabled="frozen"
                    :options="billOptions"
                />
                <InputError :message="form.errors.official_bill_id" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="planned_date">{{
                        $t('votes.form.plannedDate')
                    }}</Label>
                    <Input
                        id="planned_date"
                        v-model="form.planned_date"
                        type="date"
                        :disabled="frozen"
                    />
                    <InputError :message="form.errors.planned_date" />
                </div>
                <div class="grid gap-2">
                    <Label for="roster_date">{{
                        $t('votes.form.rosterDate')
                    }}</Label>
                    <Input
                        id="roster_date"
                        v-model="form.roster_date"
                        type="date"
                        :disabled="frozen"
                    />
                    <InputError :message="form.errors.roster_date" />
                </div>
                <p class="text-xs text-muted-foreground sm:col-span-2">
                    {{ $t('votes.form.rosterDateHelp') }}
                </p>
            </div>

            <fieldset class="grid gap-2" :disabled="frozen">
                <legend class="mb-1 text-sm font-medium">
                    {{ $t('votes.form.ourPosition') }}
                </legend>
                <div class="flex gap-6">
                    <label
                        v-for="(label, value) in options.positions"
                        :key="value"
                        class="flex items-center gap-2 text-sm"
                    >
                        <input
                            v-model="form.our_position"
                            type="radio"
                            class="disabled:opacity-50"
                            :value="value"
                        />
                        {{ label }}
                    </label>
                </div>
                <p class="text-xs text-muted-foreground">
                    {{ $t('votes.form.ourPositionHelp') }}
                </p>
                <InputError :message="form.errors.our_position" />
            </fieldset>

            <!-- A Kommission decides by a simple majority (D-106). -->
            <div
                v-if="!byCommittee"
                class="grid gap-2"
                data-test="majority-rule"
            >
                <Label for="majority_rule">{{
                    $t('votes.form.majorityRule')
                }}</Label>
                <NativeSelect
                    id="majority_rule"
                    v-model="form.majority_rule"
                    :disabled="frozen"
                    :options="options.majorityRules"
                />
                <p class="text-xs text-muted-foreground">
                    {{ $t('votes.form.majorityRuleHelp') }}
                </p>
                <InputError :message="form.errors.majority_rule" />
            </div>

            <Button
                type="submit"
                :disabled="form.processing"
                data-test="save-vote"
            >
                {{
                    vote
                        ? $t('votes.form.submitEdit')
                        : $t('votes.form.submitCreate')
                }}
            </Button>
        </form>
    </div>
</template>

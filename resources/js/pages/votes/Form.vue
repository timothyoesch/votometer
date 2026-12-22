<script setup lang="ts">
import { Head, setLayoutProps, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import TextArea from '@/components/TextArea.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/i18n';
import { index, show } from '@/routes/workspaces/affairs';
import { store, update } from '@/routes/workspaces/affairs/votes';
import type { VoteItem } from '@/types';

const props = defineProps<{
    affair: { id: string; title: string; shortNumber: string | null };
    vote: VoteItem | null;
    options: {
        councils: Record<string, string>;
        kinds: Record<string, string>;
        positions: Record<string, string>;
        majorityRules: Record<string, string>;
        bills: { id: number; label: string }[];
    };
}>();

const page = usePage();
const slug = computed(() => page.props.currentWorkspace?.slug ?? '');
const params = computed(() => ({
    workspace: slug.value,
    affair: props.affair.id,
}));
// With an official result, only title and description can change.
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
    council: props.vote?.council ?? 'NR',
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

// An array keeps the server's order (numeric keys would be sorted).
const billOptions = computed(() => [
    { value: '', label: t('votes.form.noBill') },
    ...props.options.bills.map((bill) => ({
        value: String(bill.id),
        label: bill.label,
    })),
]);

const submit = () => {
    form.transform((data) => ({
        ...data,
        official_bill_id:
            data.official_bill_id === '' ? null : Number(data.official_bill_id),
        planned_date: data.planned_date || null,
        roster_date: data.roster_date || null,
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
                <div class="grid gap-2">
                    <Label for="council">{{ $t('votes.form.council') }}</Label>
                    <NativeSelect
                        id="council"
                        v-model="form.council"
                        :disabled="frozen"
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
                        :options="options.kinds"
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

            <div class="grid gap-2">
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

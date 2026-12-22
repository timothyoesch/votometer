<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import LabelBadge from '@/components/LabelBadge.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import TextArea from '@/components/TextArea.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { sortedOptions } from '@/lib/search';
import type { AffairFormOptions } from '@/types';

type Values = {
    title: string;
    business_type_id: number | string | null;
    status: string;
    status_date: string;
    submission_date: string;
    summary: string;
    topics: number[];
    labels: string[];
};

type Initial = Omit<
    Partial<Values>,
    'status' | 'status_date' | 'submission_date' | 'summary'
> & {
    status?: string | null;
    status_date?: string | null;
    submission_date?: string | null;
    summary?: string | null;
};

const props = defineProps<{
    action: { url: string; method: 'post' | 'patch' };
    options: AffairFormOptions;
    initial?: Initial;
    /** Imported affairs: official fields come from Curia Vista. */
    imported?: boolean;
    submitLabel: string;
}>();

const form = useForm<Values>({
    title: props.initial?.title ?? '',
    business_type_id: props.initial?.business_type_id ?? '',
    status: props.initial?.status ?? '',
    status_date: props.initial?.status_date ?? '',
    submission_date: props.initial?.submission_date ?? '',
    summary: props.initial?.summary ?? '',
    topics: props.initial?.topics ?? [],
    labels: props.initial?.labels ?? [],
});

const typeOptions = [
    { value: '', label: '–' },
    ...sortedOptions(props.options.types),
];

const submit = () => {
    form.transform((data) => ({
        ...data,
        business_type_id:
            data.business_type_id === '' ? null : data.business_type_id,
    })).submit(props.action.method, props.action.url, { preserveScroll: true });
};
</script>

<template>
    <form class="space-y-6" @submit.prevent="submit">
        <p
            v-if="imported"
            class="rounded-md bg-muted p-3 text-sm text-muted-foreground"
        >
            {{ $t('affairs.show.officialFields') }}
        </p>

        <template v-if="!imported">
            <div class="grid gap-2">
                <Label for="title">{{ $t('affairs.fields.title') }}</Label>
                <Input
                    id="title"
                    v-model="form.title"
                    required
                    maxlength="500"
                />
                <InputError :message="form.errors.title" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="type">{{ $t('affairs.fields.type') }}</Label>
                    <SearchableSelect
                        id="type"
                        :model-value="String(form.business_type_id ?? '')"
                        :options="typeOptions"
                        @update:model-value="
                            (v) => (form.business_type_id = v ?? '')
                        "
                    />
                    <InputError :message="form.errors.business_type_id" />
                </div>
                <div class="grid gap-2">
                    <Label for="status">{{
                        $t('affairs.fields.status')
                    }}</Label>
                    <Input id="status" v-model="form.status" maxlength="255" />
                    <InputError :message="form.errors.status" />
                </div>
                <div class="grid gap-2">
                    <Label for="submission_date">{{
                        $t('affairs.fields.submissionDate')
                    }}</Label>
                    <Input
                        id="submission_date"
                        v-model="form.submission_date"
                        type="date"
                    />
                    <InputError :message="form.errors.submission_date" />
                </div>
                <div class="grid gap-2">
                    <Label for="status_date">{{
                        $t('affairs.fields.statusDate')
                    }}</Label>
                    <Input
                        id="status_date"
                        v-model="form.status_date"
                        type="date"
                    />
                    <InputError :message="form.errors.status_date" />
                </div>
            </div>

            <fieldset class="grid gap-2">
                <legend class="mb-2 text-sm font-medium">
                    {{ $t('affairs.fields.topics') }}
                </legend>
                <div class="grid gap-1 sm:grid-cols-2 lg:grid-cols-3">
                    <label
                        v-for="topic in options.topics"
                        :key="topic.id"
                        class="flex items-center gap-2 text-sm"
                    >
                        <input
                            v-model="form.topics"
                            type="checkbox"
                            :value="topic.id"
                            class="size-4"
                        />
                        {{ topic.name }}
                    </label>
                </div>
                <InputError :message="form.errors.topics" />
            </fieldset>
        </template>

        <div class="grid gap-2">
            <Label for="summary">{{ $t('affairs.fields.summary') }}</Label>
            <TextArea
                id="summary"
                v-model="form.summary"
                maxlength="5000"
                rows="5"
            />
            <p class="text-xs text-muted-foreground">
                {{ $t('affairs.fields.summaryHelp') }}
            </p>
            <InputError :message="form.errors.summary" />
        </div>

        <fieldset v-if="options.labels.length > 0" class="grid gap-2">
            <legend class="mb-2 text-sm font-medium">
                {{ $t('affairs.fields.labels') }}
            </legend>
            <div class="flex flex-wrap gap-3">
                <label
                    v-for="label in options.labels"
                    :key="label.id"
                    class="flex items-center gap-2 text-sm"
                >
                    <input
                        v-model="form.labels"
                        type="checkbox"
                        :value="label.id"
                        class="size-4"
                    />
                    <LabelBadge :label="label" />
                </label>
            </div>
            <InputError :message="form.errors.labels" />
        </fieldset>

        <Button
            type="submit"
            :disabled="form.processing"
            data-test="save-affair"
        >
            {{ submitLabel }}
        </Button>
    </form>
</template>

<script setup lang="ts">
import { Head, setLayoutProps, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AffairForm from '@/components/AffairForm.vue';
import Heading from '@/components/Heading.vue';
import { t } from '@/i18n';
import { edit, index, show, update } from '@/routes/workspaces/affairs';
import type { AffairFormOptions, AffairListItem } from '@/types';

const props = defineProps<{
    affair: AffairListItem & {
        businessTypeId: number | null;
        statusDate: string | null;
        submissionDate: string | null;
        summary: string | null;
    };
    options: AffairFormOptions;
}>();

const page = usePage();
const slug = computed(() => page.props.currentWorkspace?.slug ?? '');
const params = computed(() => ({
    workspace: slug.value,
    affair: props.affair.id,
}));

setLayoutProps({
    breadcrumbs: [
        { title: t('nav.affairs'), href: index(slug.value) },
        {
            title: props.affair.shortNumber ?? props.affair.title,
            href: show(params.value),
        },
        { title: t('common.edit'), href: edit(params.value) },
    ],
});
</script>

<template>
    <Head :title="affair.title" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6">
        <Heading :title="affair.title" />
        <AffairForm
            :action="{ url: update(params).url, method: 'patch' }"
            :options="options"
            :imported="affair.imported"
            :submit-label="$t('common.save')"
            :initial="{
                title: affair.title,
                business_type_id: affair.businessTypeId,
                status: affair.status,
                status_date: affair.statusDate,
                submission_date: affair.submissionDate,
                summary: affair.summary,
                topics: affair.topics.map((topic) => topic.id),
                labels: affair.labels.map((label) => label.id),
            }"
        />
    </div>
</template>

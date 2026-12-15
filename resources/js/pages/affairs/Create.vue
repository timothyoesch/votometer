<script setup lang="ts">
import { Head, setLayoutProps, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AffairForm from '@/components/AffairForm.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/i18n';
import {
    create,
    importMethod,
    index,
    store,
} from '@/routes/workspaces/affairs';
import type { AffairFormOptions } from '@/types';

const props = defineProps<{
    options: AffairFormOptions;
    /** From «Resultat hinzufügen»: the affair that the pasted result belongs to. */
    number: string | null;
    reference: string | null;
}>();

const page = usePage();
const slug = computed(() => page.props.currentWorkspace?.slug ?? '');

setLayoutProps({
    breadcrumbs: [
        { title: t('nav.affairs'), href: index(slug.value) },
        { title: t('affairs.create.pageTitle'), href: create(slug.value) },
    ],
});

const importForm = useForm({
    short_number: props.number ?? '',
    reference: props.reference,
});
const submitImport = () =>
    importForm.post(importMethod(slug.value).url, { preserveScroll: true });
</script>

<template>
    <Head :title="$t('affairs.create.pageTitle')" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-10 p-4 md:p-6">
        <h1 class="sr-only">{{ $t('affairs.create.pageTitle') }}</h1>

        <section class="space-y-4">
            <Heading
                variant="small"
                :title="$t('affairs.create.importHeading')"
                :description="$t('affairs.create.importDescription')"
            />
            <form
                class="flex flex-col gap-3 sm:flex-row sm:items-start"
                @submit.prevent="submitImport"
            >
                <div class="grid flex-1 gap-2">
                    <Label for="short_number" class="sr-only">{{
                        $t('affairs.create.shortNumber')
                    }}</Label>
                    <Input
                        id="short_number"
                        v-model="importForm.short_number"
                        required
                        autofocus
                        inputmode="decimal"
                        :placeholder="
                            $t('affairs.create.shortNumberPlaceholder')
                        "
                    />
                    <InputError :message="importForm.errors.short_number" />
                </div>
                <Button
                    type="submit"
                    :disabled="importForm.processing"
                    data-test="import-affair"
                >
                    <Spinner v-if="importForm.processing" />
                    {{
                        importForm.processing
                            ? $t('affairs.create.importing')
                            : $t('affairs.create.importSubmit')
                    }}
                </Button>
            </form>
        </section>

        <section class="space-y-4">
            <Heading
                variant="small"
                :title="$t('affairs.create.manualHeading')"
                :description="$t('affairs.create.manualDescription')"
            />
            <AffairForm
                :action="{ url: store(slug).url, method: 'post' }"
                :options="options"
                :submit-label="$t('affairs.create.manualSubmit')"
            />
        </section>
    </div>
</template>

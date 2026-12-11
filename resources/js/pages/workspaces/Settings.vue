<script setup lang="ts">
import { Form, Head, setLayoutProps } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/i18n';
import { edit, show, update } from '@/routes/workspaces';

const props = defineProps<{
    workspace: { name: string; slug: string };
}>();

setLayoutProps({
    breadcrumbs: [
        { title: props.workspace.name, href: show(props.workspace.slug) },
        { title: t('nav.workspaceSettings'), href: edit(props.workspace.slug) },
    ],
});
</script>

<template>
    <Head :title="$t('workspaces.settings.pageTitle')" />

    <div class="mx-auto flex w-full max-w-2xl flex-col gap-6 p-4 md:p-6">
        <h1 class="sr-only">{{ $t('workspaces.settings.pageTitle') }}</h1>

        <Heading
            variant="small"
            :title="$t('workspaces.settings.heading')"
            :description="$t('workspaces.settings.description')"
        />

        <Form
            v-bind="update.form(workspace.slug)"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="name">{{ $t('fields.name') }}</Label>
                <Input
                    id="name"
                    name="name"
                    :default-value="workspace.name"
                    required
                    maxlength="100"
                />
                <InputError :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="slug">{{
                    $t('workspaces.settings.address')
                }}</Label>
                <Input
                    id="slug"
                    :default-value="`/w/${workspace.slug}`"
                    readonly
                    disabled
                />
            </div>

            <Button
                type="submit"
                :disabled="processing"
                data-test="save-workspace"
            >
                {{ $t('common.save') }}
            </Button>
        </Form>
    </div>
</template>

<script setup lang="ts">
import { Form, Head, Link, setLayoutProps, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/i18n';
import { edit, show, update } from '@/routes/workspaces';
import { show as dataPage } from '@/routes/workspaces/data';

const props = defineProps<{
    workspace: { name: string; slug: string; committeeWork: boolean };
}>();

setLayoutProps({
    breadcrumbs: [
        { title: props.workspace.name, href: show(props.workspace.slug) },
        { title: t('nav.workspaceSettings'), href: edit(props.workspace.slug) },
    ],
});
const page = usePage();
const isOwner = computed(() => page.props.currentWorkspace?.role === 'owner');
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

            <fieldset class="space-y-2 border-t pt-6">
                <legend class="mb-2 text-base font-medium">
                    {{ $t('workspaces.settings.committeeWork.heading') }}
                </legend>
                <!-- Unchecked boxes send nothing: the hidden field sends «off». -->
                <input type="hidden" name="committee_work" value="0" />
                <label class="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        name="committee_work"
                        value="1"
                        class="size-4"
                        :checked="workspace.committeeWork"
                        data-test="committee-work"
                    />
                    {{ $t('workspaces.settings.committeeWork.label') }}
                </label>
                <p class="text-sm text-muted-foreground">
                    {{ $t('workspaces.settings.committeeWork.description') }}
                </p>
                <InputError :message="errors.committee_work" />
            </fieldset>

            <Button
                type="submit"
                :disabled="processing"
                data-test="save-workspace"
            >
                {{ $t('common.save') }}
            </Button>
        </Form>

        <!-- Export and deletion (D-111), owners only. -->
        <p v-if="isOwner" class="border-t pt-4 text-sm">
            <Link
                :href="dataPage(workspace.slug)"
                class="underline"
                data-test="data-link"
                >{{ $t('data.link') }}</Link
            >
        </p>
    </div>
</template>

<script setup lang="ts">
import {
    Head,
    router,
    setLayoutProps,
    useForm,
    usePage,
} from '@inertiajs/vue3';
import { Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import LabelBadge from '@/components/LabelBadge.vue';
import LabelColorPicker from '@/components/LabelColorPicker.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/i18n';
import { destroy, index, store, update } from '@/routes/workspaces/labels';
import type { LabelChip } from '@/types';

type LabelRow = LabelChip & { affairsCount: number };

const props = defineProps<{
    labels: LabelRow[];
    palette: string[];
    can: { manage: boolean };
}>();

const page = usePage();
const slug = computed(() => page.props.currentWorkspace?.slug ?? '');

setLayoutProps({
    breadcrumbs: [{ title: t('nav.labels'), href: index(slug.value) }],
});

// New labels start with the first palette colour not used yet.
const nextColor = () => {
    const used = new Set(props.labels.map((l) => l.color.toUpperCase()));

    return props.palette.find((c) => !used.has(c)) ?? props.palette[0];
};
const form = useForm({ name: '', color: nextColor() });
const add = () =>
    form.post(store(slug.value).url, {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('name');
            form.color = nextColor();
        },
    });

const recolor = (label: LabelRow, color: string) =>
    router.patch(
        update({ workspace: slug.value, label: label.id }).url,
        { name: label.name, color },
        { preserveScroll: true },
    );

const rename = (label: LabelRow, name: string) => {
    if (name.trim() && name.trim() !== label.name) {
        router.patch(
            update({ workspace: slug.value, label: label.id }).url,
            { name, color: label.color },
            { preserveScroll: true },
        );
    }
};

const toDelete = ref<LabelRow | null>(null);
const remove = () => {
    if (!toDelete.value) return;
    router.delete(
        destroy({ workspace: slug.value, label: toDelete.value.id }).url,
        {
            preserveScroll: true,
            onFinish: () => (toDelete.value = null),
        },
    );
};
</script>

<template>
    <Head :title="$t('labels.pageTitle')" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6">
        <Heading
            :title="$t('labels.heading')"
            :description="$t('labels.description')"
        />

        <p
            v-if="labels.length === 0"
            class="rounded-lg border border-dashed p-6 text-sm text-muted-foreground"
        >
            {{ $t('labels.empty') }}
        </p>
        <ul v-else class="divide-y rounded-lg border">
            <li
                v-for="label in labels"
                :key="label.id"
                class="flex items-center gap-3 p-3"
            >
                <template v-if="can.manage">
                    <LabelColorPicker
                        :model-value="label.color"
                        :palette="palette"
                        @update:model-value="(color) => recolor(label, color)"
                    />
                    <Input
                        :default-value="label.name"
                        :aria-label="$t('labels.name')"
                        class="max-w-xs"
                        maxlength="60"
                        @change="
                            (e: Event) =>
                                rename(
                                    label,
                                    (e.target as HTMLInputElement).value,
                                )
                        "
                    />
                </template>
                <LabelBadge v-else :label="label" />
                <span class="flex-1 text-sm text-muted-foreground">
                    {{
                        $t(
                            'labels.affairsCount',
                            { count: label.affairsCount },
                            label.affairsCount,
                        )
                    }}
                </span>
                <Button
                    v-if="can.manage"
                    variant="ghost"
                    size="icon"
                    class="text-destructive"
                    :aria-label="$t('common.delete')"
                    @click="toDelete = label"
                >
                    <Trash2 class="size-4" />
                </Button>
            </li>
        </ul>

        <form
            v-if="can.manage"
            class="flex flex-row flex-wrap items-start gap-3"
            @submit.prevent="add"
        >
            <div class="grid min-w-48 flex-1 gap-2">
                <Label for="label-name" class="sr-only">{{
                    $t('labels.name')
                }}</Label>
                <Input
                    id="label-name"
                    v-model="form.name"
                    required
                    maxlength="60"
                    :placeholder="$t('labels.name')"
                />
                <InputError :message="form.errors.name" />
            </div>
            <div class="flex h-9 items-center">
                <LabelColorPicker v-model="form.color" :palette="palette" />
            </div>
            <Button
                type="submit"
                :disabled="form.processing"
                data-test="add-label"
                >{{ $t('labels.add') }}</Button
            >
        </form>
    </div>

    <ConfirmDialog
        :open="toDelete !== null"
        :title="$t('labels.deleteTitle', { name: toDelete?.name ?? '' })"
        :description="$t('labels.deleteDescription')"
        :confirm-label="$t('common.delete')"
        @update:open="(open) => !open && (toDelete = null)"
        @confirm="remove"
    />
</template>

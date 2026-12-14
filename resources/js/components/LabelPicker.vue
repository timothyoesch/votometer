<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Check, Plus, Tags } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import LabelBadge from '@/components/LabelBadge.vue';
import { Input } from '@/components/ui/input';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { update } from '@/routes/workspaces/affairs/labels';
import { index as labelsIndex } from '@/routes/workspaces/labels';
import type { LabelChip } from '@/types';

/**
 * Quick label assignment (D-063): tick existing labels or create a new one by
 * typing its name. Every change is saved at once.
 */
const props = defineProps<{
    workspace: string;
    affairId: string;
    /** All labels of the workspace. */
    labels: LabelChip[];
    /** Labels of this affair. */
    selected: LabelChip[];
    canCreate: boolean;
    reloadOnly?: string[];
}>();

const open = ref(false);
const query = ref('');
const processing = ref(false);
const ids = ref<string[]>(props.selected.map((l) => l.id));
watch(
    () => props.selected,
    (selected) => (ids.value = selected.map((l) => l.id)),
);

const normalized = computed(() => query.value.trim().toLowerCase());
const filtered = computed(() =>
    props.labels.filter((l) => l.name.toLowerCase().includes(normalized.value)),
);
const canOfferCreate = computed(
    () =>
        props.canCreate &&
        normalized.value !== '' &&
        !props.labels.some((l) => l.name.toLowerCase() === normalized.value),
);

const save = (labels: string[], create: string | null = null) => {
    ids.value = labels;
    router.put(
        update({ workspace: props.workspace, affair: props.affairId }).url,
        { labels, create },
        {
            preserveScroll: true,
            preserveState: true,
            only: props.reloadOnly,
            onStart: () => (processing.value = true),
            onFinish: () => (processing.value = false),
            onSuccess: () => {
                if (create) query.value = '';
            },
        },
    );
};

const toggle = (label: LabelChip) =>
    save(
        ids.value.includes(label.id)
            ? ids.value.filter((id) => id !== label.id)
            : [...ids.value, label.id],
    );

const create = () => {
    if (canOfferCreate.value) save(ids.value, query.value.trim());
};

const onEnter = () => {
    if (canOfferCreate.value) create();
    else if (filtered.value.length === 1) toggle(filtered.value[0]);
};
</script>

<template>
    <Popover v-model:open="open">
        <PopoverTrigger as-child>
            <button
                type="button"
                class="inline-flex items-center gap-1 rounded-full border border-dashed px-2 py-0.5 text-xs text-muted-foreground transition-colors hover:border-solid hover:text-foreground"
                :aria-label="$t('labels.picker.trigger')"
                data-test="label-picker"
            >
                <Tags class="size-3.5" />
                <span>{{ $t('labels.picker.trigger') }}</span>
            </button>
        </PopoverTrigger>
        <PopoverContent align="start" class="w-72 space-y-2 p-2">
            <Input
                v-model="query"
                :placeholder="
                    canCreate
                        ? $t('labels.picker.searchOrCreate')
                        : $t('labels.picker.search')
                "
                class="h-8"
                data-test="label-picker-search"
                @keydown.enter.prevent="onEnter"
            />
            <ul class="max-h-60 overflow-y-auto" role="listbox">
                <li v-for="label in filtered" :key="label.id">
                    <button
                        type="button"
                        role="option"
                        :aria-selected="ids.includes(label.id)"
                        class="flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-left hover:bg-muted"
                        :disabled="processing"
                        :data-test="`label-option-${label.name}`"
                        @click="toggle(label)"
                    >
                        <Check
                            class="size-4 shrink-0"
                            :class="ids.includes(label.id) ? '' : 'invisible'"
                        />
                        <LabelBadge :label="label" />
                    </button>
                </li>
                <li
                    v-if="filtered.length === 0 && !canOfferCreate"
                    class="px-2 py-1.5 text-sm text-muted-foreground"
                >
                    {{ $t('labels.picker.none') }}
                </li>
            </ul>
            <button
                v-if="canOfferCreate"
                type="button"
                class="flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-left text-sm hover:bg-muted"
                :disabled="processing"
                data-test="label-picker-create"
                @click="create"
            >
                <Plus class="size-4 shrink-0" />
                {{ $t('labels.picker.create', { name: query.trim() }) }}
            </button>
            <p class="border-t px-2 pt-2 text-xs text-muted-foreground">
                {{ $t('labels.picker.help') }}
                <Link
                    :href="labelsIndex(workspace)"
                    class="underline hover:text-foreground"
                    >{{ $t('labels.picker.manage') }}</Link
                >
            </p>
        </PopoverContent>
    </Popover>
</template>

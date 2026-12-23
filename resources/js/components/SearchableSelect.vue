<script setup lang="ts">
import { Check, ChevronsUpDown } from '@lucide/vue';
import { useDebounceFn } from '@vueuse/core';
import {
    ComboboxContent,
    ComboboxGroup,
    ComboboxInput,
    ComboboxItem,
    ComboboxItemIndicator,
    ComboboxLabel,
    ComboboxRoot,
    ComboboxViewport,
    PopoverContent,
    PopoverPortal,
    PopoverRoot,
    PopoverTrigger,
} from 'reka-ui';
import type { HTMLAttributes } from 'vue';
import { computed, nextTick, ref, watch } from 'vue';
import { Spinner } from '@/components/ui/spinner';
import { getJson } from '@/lib/http';
import { matches } from '@/lib/search';
import type { SearchableOption } from '@/lib/search';
import { cn } from '@/lib/utils';

/**
 * A select with a search field, for options from workspace or parliament
 * data (D-091). Takes the same options and v-model as NativeSelect: the
 * option with the value '' is the empty choice and always comes first. An
 * array keeps its order and may carry groups; an object with numeric keys
 * would be sorted by key.
 *
 * With searchUrl, the server searches once something is typed (lists that
 * grow without limit); the options are then what is shown before.
 */
defineOptions({ inheritAttrs: false });

const props = defineProps<{
    options: Record<string, string> | SearchableOption[];
    id?: string;
    class?: HTMLAttributes['class'];
    disabled?: boolean;
    /** Shown when nothing is chosen and there is no empty choice. */
    placeholder?: string;
    /** Server search: the URL for a query; it answers { options }. */
    searchUrl?: (query: string) => string;
    /** The chosen option's label, if it isn't among the options. */
    selectedLabel?: string;
}>();

const model = defineModel<string>();

// reka refuses '' as an item value, because it uses it for «nothing chosen».
const NONE = '\u0000none';
const toKey = (value: string) => (value === '' ? NONE : value);
const fromKey = (key: string) => (key === NONE ? '' : key);

// Each value once: a repeated value would be listed twice and couldn't be
// told apart when chosen. The first one wins.
const list = computed<SearchableOption[]>(() => {
    const options = Array.isArray(props.options)
        ? props.options
        : Object.entries(props.options).map(([value, label]) => ({
              value,
              label,
          }));
    const seenValues = new Set<string>();
    return options.filter(
        (o) => !seenValues.has(o.value) && !!seenValues.add(o.value),
    );
});
const emptyChoice = computed(() => list.value.find((o) => o.value === ''));
const choices = computed(() => list.value.filter((o) => o.value !== ''));

const open = ref(false);
const searchTerm = ref('');

// --- Server search ------------------------------------------------------------
const remote = ref<SearchableOption[] | null>(null);
const searching = ref(false);
const failed = ref(false);
/** Labels of options found on the server, to show the chosen one. */
const seen = ref<Record<string, string>>({});

// Only the answer to the latest query counts.
let current = 0;
const ask = useDebounceFn(async (query: string, mine: number) => {
    if (mine !== current || !props.searchUrl) return;
    try {
        const response = await getJson<{ options: SearchableOption[] }>(
            props.searchUrl(query),
        );
        if (mine !== current) return;
        remote.value = response.options;
        for (const option of response.options) {
            seen.value[option.value] = option.label;
        }
    } catch {
        if (mine === current) failed.value = true;
    } finally {
        if (mine === current) searching.value = false;
    }
}, 250);

watch(searchTerm, (value) => {
    if (!props.searchUrl) return;
    const query = value.trim();
    const mine = ++current;
    failed.value = false;
    if (query === '') {
        remote.value = null;
        searching.value = false;
        return;
    }
    searching.value = true;
    void ask(query, mine);
});

// --- What is shown --------------------------------------------------------------
const visible = computed(() => {
    const query = searchTerm.value;
    if (props.searchUrl && query.trim() !== '' && remote.value !== null) {
        return remote.value.filter((o) => o.value !== '');
    }
    // Before the server answers, the given options are filtered here.
    return choices.value.filter((o) =>
        matches(`${o.label} ${o.description ?? ''}`, query),
    );
});

const showEmptyChoice = computed(
    () =>
        emptyChoice.value !== undefined &&
        matches(emptyChoice.value.label, searchTerm.value),
);

const groups = computed(() => {
    const result: { label?: string; options: SearchableOption[] }[] = [];
    for (const option of visible.value) {
        let group = result.find((g) => g.label === option.group);
        if (!group) {
            group = { label: option.group, options: [] };
            result.push(group);
        }
        group.options.push(option);
    }
    return result;
});

const nothingFound = computed(
    () =>
        !searching.value &&
        !failed.value &&
        visible.value.length === 0 &&
        !showEmptyChoice.value,
);

const chosenLabel = computed(() => {
    const value = model.value ?? '';
    const option = list.value.find((o) => o.value === value);
    if (option) return option.label;
    if (value === '') return '';
    return seen.value[value] ?? props.selectedLabel ?? value;
});

const key = computed(() => toKey(model.value ?? ''));
const choose = (value: unknown) => {
    if (typeof value !== 'string') return;
    model.value = fromKey(value);
    open.value = false;
};

watch(open, (isOpen) => {
    if (!isOpen) searchTerm.value = '';
});

// Typing on the closed field opens it and starts the search, as a native
// select jumps to the first match.
const typeToOpen = async (event: KeyboardEvent) => {
    if (
        props.disabled ||
        open.value ||
        event.key.length !== 1 ||
        event.key === ' ' ||
        event.ctrlKey ||
        event.metaKey ||
        event.altKey
    ) {
        return;
    }
    event.preventDefault();
    open.value = true;
    await nextTick();
    await nextTick();
    searchTerm.value = event.key;
};
</script>

<template>
    <!-- The field may be narrower than the chosen label: it is cut off with
         «…», and the whole label is in the title. -->
    <PopoverRoot v-model:open="open">
        <PopoverTrigger as-child :disabled="disabled">
            <button
                :id="id"
                type="button"
                role="combobox"
                aria-haspopup="listbox"
                :aria-expanded="open"
                :disabled="disabled"
                :title="chosenLabel || undefined"
                v-bind="$attrs"
                :class="
                    cn(
                        'flex h-9 w-full max-w-full min-w-0 items-center justify-between gap-2 overflow-hidden rounded-md border border-input bg-transparent px-3 py-1 text-left text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 md:text-sm dark:bg-input/30',
                        props.class,
                    )
                "
                @keydown="typeToOpen"
            >
                <span
                    class="min-w-0 flex-1 truncate"
                    :class="{ 'text-muted-foreground': chosenLabel === '' }"
                    data-slot="searchable-select-value"
                    >{{ chosenLabel || placeholder || '–' }}</span
                >
                <ChevronsUpDown
                    class="size-4 shrink-0 opacity-50"
                    aria-hidden="true"
                />
            </button>
        </PopoverTrigger>

        <PopoverPortal>
            <PopoverContent
                align="start"
                :side-offset="4"
                class="z-50 w-(--reka-popover-trigger-width) min-w-56 overflow-hidden rounded-md border bg-popover p-0 text-popover-foreground shadow-md outline-hidden data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0"
                data-slot="searchable-select-content"
            >
                <ComboboxRoot
                    :model-value="key"
                    :open="true"
                    ignore-filter
                    :reset-search-term-on-blur="false"
                    :reset-search-term-on-select="false"
                    @update:model-value="choose"
                >
                    <div class="relative border-b">
                        <ComboboxInput
                            v-model="searchTerm"
                            auto-focus
                            :placeholder="$t('common.searchPlaceholder')"
                            :aria-label="$t('common.search')"
                            maxlength="100"
                            autocomplete="off"
                            class="h-9 w-full bg-transparent px-3 text-base outline-none placeholder:text-muted-foreground md:text-sm"
                            data-slot="searchable-select-search"
                        />
                        <Spinner
                            v-if="searching"
                            class="absolute top-2.5 right-3"
                            aria-hidden="true"
                        />
                    </div>
                    <!-- The list is a layer of its own and gets Escape first. -->
                    <ComboboxContent @escape-key-down="open = false">
                        <ComboboxViewport class="max-h-72 overflow-y-auto p-1">
                            <ComboboxItem
                                v-if="showEmptyChoice && emptyChoice"
                                :value="NONE"
                                :text-value="emptyChoice.label"
                                class="relative flex cursor-default items-center gap-2 rounded-sm py-1.5 pr-8 pl-2 text-sm text-muted-foreground outline-none select-none data-highlighted:bg-accent data-highlighted:text-accent-foreground"
                                data-slot="searchable-select-option"
                                data-value=""
                            >
                                {{ emptyChoice.label }}
                                <ComboboxItemIndicator
                                    class="absolute right-2 flex items-center"
                                >
                                    <Check class="size-4" aria-hidden="true" />
                                </ComboboxItemIndicator>
                            </ComboboxItem>
                            <ComboboxGroup
                                v-for="group in groups"
                                :key="group.label ?? ''"
                            >
                                <ComboboxLabel
                                    v-if="group.label"
                                    class="px-2 py-1.5 text-xs font-medium text-muted-foreground"
                                    data-slot="searchable-select-group"
                                    >{{ group.label }}</ComboboxLabel
                                >
                                <ComboboxItem
                                    v-for="option in group.options"
                                    :key="option.value"
                                    :value="option.value"
                                    :text-value="option.label"
                                    class="relative flex cursor-default items-center gap-2 rounded-sm py-1.5 pr-8 pl-2 text-sm outline-none select-none data-highlighted:bg-accent data-highlighted:text-accent-foreground"
                                    data-slot="searchable-select-option"
                                    :data-value="option.value"
                                >
                                    <span class="grid min-w-0">
                                        <span class="truncate">{{
                                            option.label
                                        }}</span>
                                        <span
                                            v-if="option.description"
                                            class="truncate text-xs text-muted-foreground"
                                            >{{ option.description }}</span
                                        >
                                    </span>
                                    <ComboboxItemIndicator
                                        class="absolute right-2 flex items-center"
                                    >
                                        <Check
                                            class="size-4"
                                            aria-hidden="true"
                                        />
                                    </ComboboxItemIndicator>
                                </ComboboxItem>
                            </ComboboxGroup>
                            <p
                                class="px-2 py-1.5 text-sm text-muted-foreground empty:hidden"
                                role="status"
                            >
                                <template
                                    v-if="searching && visible.length === 0"
                                    >{{ $t('common.searching') }}</template
                                >
                                <span
                                    v-else-if="failed"
                                    class="text-destructive"
                                    >{{ $t('common.searchFailed') }}</span
                                >
                                <template v-else-if="nothingFound">{{
                                    $t('common.noMatches')
                                }}</template>
                            </p>
                        </ComboboxViewport>
                    </ComboboxContent>
                </ComboboxRoot>
            </PopoverContent>
        </PopoverPortal>
    </PopoverRoot>
</template>

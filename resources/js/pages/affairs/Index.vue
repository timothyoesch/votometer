<script setup lang="ts">
import { Head, Link, router, setLayoutProps, usePage } from '@inertiajs/vue3';
import { FileInput, Plus, Search, SlidersHorizontal, X } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import LabelBadge from '@/components/LabelBadge.vue';
import LabelPicker from '@/components/LabelPicker.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDate } from '@/composables/useFormat';
import { t } from '@/i18n';
import { labelOf, sortedOptions } from '@/lib/search';
import type { SearchableOption } from '@/lib/search';
import { create, index, show } from '@/routes/workspaces/affairs';
import { create as importResult } from '@/routes/workspaces/results';
import type { AffairListItem, LabelChip, TopicChip } from '@/types';

type Filters = {
    q?: string;
    topic?: string;
    label?: string;
    type?: string;
    status?: string;
    council?: string;
};

const props = defineProps<{
    affairs: {
        data: AffairListItem[];
        current_page: number;
        last_page: number;
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: Filters;
    options: {
        topics: TopicChip[];
        labels: LabelChip[];
        types: Record<string, string>;
        statuses: string[];
        councils: Record<string, string>;
    };
    can: { create: boolean; labels: boolean };
}>();

const page = usePage();
const slug = computed(() => page.props.currentWorkspace?.slug ?? '');

setLayoutProps({
    breadcrumbs: [{ title: t('nav.affairs'), href: index(slug.value) }],
});

const state = reactive<Filters>({
    q: props.filters.q ?? '',
    topic: props.filters.topic ? String(props.filters.topic) : '',
    label: props.filters.label ?? '',
    type: props.filters.type ? String(props.filters.type) : '',
    status: props.filters.status ?? '',
    council: props.filters.council ?? '',
});

const withAll = (options: Record<string, string>): Record<string, string> => ({
    '': t('common.all'),
    ...options,
});
const all = (): SearchableOption => ({ value: '', label: t('common.all') });
const topicOptions = computed(() => [
    all(),
    ...props.options.topics.map((topic) => ({
        value: String(topic.id),
        label: topic.name,
    })),
]);
const labelOptions = computed(() => [
    all(),
    ...props.options.labels.map((label) => ({
        value: label.id,
        label: label.name,
    })),
]);
const typeOptions = computed(() => [
    all(),
    ...sortedOptions(props.options.types),
]);
const statusOptions = computed(() => [
    all(),
    ...props.options.statuses.map((status) => ({
        value: status,
        label: status,
    })),
]);

const hasFilters = computed(() => Object.values(state).some((value) => value));

// Search stays visible; the other filters sit behind «Filter» and show as
// removable chips while active.
type FilterKey = 'topic' | 'label' | 'type' | 'council' | 'status';
const filtersOpen = ref(false);
const activeFilters = computed(() => {
    const labelFor: Record<FilterKey, (value: string) => string> = {
        topic: (value) => labelOf(topicOptions.value, value),
        label: (value) => labelOf(labelOptions.value, value),
        type: (value) => labelOf(typeOptions.value, value),
        council: (value) => props.options.councils[value] ?? value,
        status: (value) => value,
    };

    return (Object.keys(labelFor) as FilterKey[])
        .filter((key) => state[key])
        .map((key) => ({
            key,
            name: t(`affairs.filters.${key}`),
            value: labelFor[key](String(state[key])),
        }));
});
const filterByLabel = (label: LabelChip) => (state.label = label.id);

let timer: ReturnType<typeof setTimeout> | undefined;
watch(
    state,
    () => {
        clearTimeout(timer);
        timer = setTimeout(() => {
            const query = Object.fromEntries(
                Object.entries(state).filter(([, value]) => value),
            );
            router.get(index(slug.value).url, query, {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            });
        }, 300);
    },
    { deep: true },
);

const reset = () => {
    Object.assign(state, {
        q: '',
        topic: '',
        label: '',
        type: '',
        status: '',
        council: '',
    });
};
</script>

<template>
    <Head :title="$t('affairs.index.pageTitle')" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 md:p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                :title="$t('affairs.index.heading')"
                :description="$t('affairs.index.description')"
            />
            <div v-if="can.create" class="flex flex-wrap gap-2">
                <Button variant="outline" as-child>
                    <Link :href="importResult(slug)" data-test="import-result">
                        <FileInput class="size-4" />
                        {{ $t('results.import.button') }}
                    </Link>
                </Button>
                <Button as-child>
                    <Link :href="create(slug)" data-test="new-affair">
                        <Plus class="size-4" />
                        {{ $t('affairs.index.new') }}
                    </Link>
                </Button>
            </div>
        </div>

        <div class="space-y-3">
            <div class="flex flex-wrap items-center gap-2">
                <div class="relative min-w-48 flex-1">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        id="q"
                        v-model="state.q"
                        type="search"
                        class="pl-8"
                        :aria-label="$t('common.search')"
                        :placeholder="$t('affairs.index.searchPlaceholder')"
                    />
                </div>
                <Button
                    variant="outline"
                    :aria-expanded="filtersOpen"
                    aria-controls="affair-filters"
                    data-test="toggle-filters"
                    @click="filtersOpen = !filtersOpen"
                >
                    <SlidersHorizontal class="size-4" />
                    {{ $t('affairs.filters.toggle') }}
                    <Badge
                        v-if="activeFilters.length"
                        variant="secondary"
                        class="tabular-nums"
                        >{{ activeFilters.length }}</Badge
                    >
                </Button>
            </div>

            <div
                v-show="filtersOpen"
                id="affair-filters"
                class="grid gap-3 rounded-lg border p-4 sm:grid-cols-2 lg:grid-cols-5"
            >
                <div class="grid gap-1">
                    <Label for="topic">{{ $t('affairs.filters.topic') }}</Label>
                    <SearchableSelect
                        id="topic"
                        v-model="state.topic"
                        :options="topicOptions"
                    />
                </div>
                <div class="grid gap-1">
                    <Label for="label">{{ $t('affairs.filters.label') }}</Label>
                    <SearchableSelect
                        id="label"
                        v-model="state.label"
                        :options="labelOptions"
                    />
                </div>
                <div class="grid gap-1">
                    <Label for="type">{{ $t('affairs.filters.type') }}</Label>
                    <SearchableSelect
                        id="type"
                        v-model="state.type"
                        :options="typeOptions"
                    />
                </div>
                <div class="grid gap-1">
                    <Label for="council">{{
                        $t('affairs.filters.council')
                    }}</Label>
                    <NativeSelect
                        id="council"
                        v-model="state.council"
                        :options="withAll(options.councils)"
                    />
                </div>
                <div class="grid gap-1">
                    <Label for="status">{{
                        $t('affairs.filters.status')
                    }}</Label>
                    <SearchableSelect
                        id="status"
                        v-model="state.status"
                        :options="statusOptions"
                    />
                </div>
            </div>

            <div
                v-if="activeFilters.length"
                class="flex flex-wrap items-center gap-2 text-xs"
                data-test="active-filters"
            >
                <button
                    v-for="filter in activeFilters"
                    :key="filter.key"
                    type="button"
                    class="inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 hover:bg-muted"
                    :aria-label="
                        $t('affairs.filters.remove', {
                            name: filter.name,
                            value: filter.value,
                        })
                    "
                    @click="state[filter.key] = ''"
                >
                    <span class="text-muted-foreground"
                        >{{ filter.name }}:</span
                    >
                    {{ filter.value }}
                    <X class="size-3" />
                </button>
                <Button variant="ghost" size="sm" @click="reset">{{
                    $t('common.reset')
                }}</Button>
            </div>
        </div>

        <p
            v-if="affairs.data.length === 0"
            class="rounded-lg border border-dashed p-6 text-sm text-muted-foreground"
            data-test="no-affairs"
        >
            {{
                hasFilters
                    ? $t('affairs.index.noResults')
                    : $t('affairs.index.empty')
            }}
        </p>

        <template v-else>
            <p class="text-sm text-muted-foreground">
                {{
                    $t(
                        'affairs.index.count',
                        { count: affairs.total },
                        affairs.total,
                    )
                }}
            </p>

            <ul class="divide-y rounded-lg border" data-test="affair-list">
                <li
                    v-for="affair in affairs.data"
                    :key="affair.id"
                    class="relative flex flex-col gap-1.5 p-4 transition-colors hover:bg-muted/50"
                >
                    <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                        <span
                            v-if="affair.shortNumber"
                            class="font-mono text-sm text-muted-foreground"
                        >
                            {{ affair.shortNumber }}
                        </span>
                        <!-- The title link covers the whole row; labels and the picker sit above it. -->
                        <Link
                            :href="show({ workspace: slug, affair: affair.id })"
                            class="font-medium after:absolute after:inset-0"
                            >{{ affair.title }}</Link
                        >
                    </div>
                    <div
                        class="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground"
                    >
                        <Badge v-if="affair.type" variant="outline">{{
                            affair.type
                        }}</Badge>
                        <span v-if="affair.status">{{ affair.status }}</span>
                        <span v-if="!affair.imported"
                            ><template v-if="affair.type || affair.status"
                                >·
                            </template>
                            {{ $t('affairs.index.manual') }}</span
                        >
                        <span
                            v-if="affair.labels.length || can.labels"
                            class="relative z-10 ml-1 flex flex-wrap items-center gap-1.5"
                        >
                            <button
                                v-for="label in affair.labels"
                                :key="label.id"
                                type="button"
                                :title="$t('affairs.filters.byLabel')"
                                @click="filterByLabel(label)"
                            >
                                <LabelBadge :label="label" />
                            </button>
                            <LabelPicker
                                v-if="can.labels"
                                :workspace="slug"
                                :affair-id="affair.id"
                                :labels="options.labels"
                                :selected="affair.labels"
                                :can-create="can.labels"
                                :reload-only="['affairs', 'options']"
                            />
                        </span>
                    </div>
                    <p class="text-xs">
                        <template v-if="affair.nextVote">
                            {{
                                $t('affairs.index.nextVote', {
                                    council: affair.nextVote.council,
                                    date: formatDate(
                                        affair.nextVote.plannedDate ?? '',
                                    ),
                                })
                            }}
                            – {{ affair.nextVote.title }}
                        </template>
                        <span v-else class="text-muted-foreground">{{
                            $t('affairs.index.noNextVote')
                        }}</span>
                    </p>
                </li>
            </ul>

            <nav
                v-if="affairs.last_page > 1"
                class="flex items-center justify-between text-sm"
            >
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="!affairs.prev_page_url"
                    as-child
                >
                    <Link
                        v-if="affairs.prev_page_url"
                        :href="affairs.prev_page_url"
                        preserve-scroll
                    >
                        {{ $t('common.previous') }}
                    </Link>
                    <span v-else>{{ $t('common.previous') }}</span>
                </Button>
                <span class="text-muted-foreground"
                    >{{ affairs.current_page }} / {{ affairs.last_page }}</span
                >
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="!affairs.next_page_url"
                    as-child
                >
                    <Link
                        v-if="affairs.next_page_url"
                        :href="affairs.next_page_url"
                        preserve-scroll
                    >
                        {{ $t('common.next') }}
                    </Link>
                    <span v-else>{{ $t('common.next') }}</span>
                </Button>
            </nav>
        </template>
    </div>
</template>

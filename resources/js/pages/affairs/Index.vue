<script setup lang="ts">
import { Head, Link, router, setLayoutProps, usePage } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed, reactive, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import LabelBadge from '@/components/LabelBadge.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDate } from '@/composables/useFormat';
import { t } from '@/i18n';
import { create, index, show } from '@/routes/workspaces/affairs';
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
    can: { create: boolean };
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

const withAll = (options: Record<string, string>) => ({
    '': t('common.all'),
    ...options,
});
const topicOptions = computed(() =>
    withAll(
        Object.fromEntries(
            props.options.topics.map((topic) => [String(topic.id), topic.name]),
        ),
    ),
);
const labelOptions = computed(() =>
    withAll(
        Object.fromEntries(
            props.options.labels.map((label) => [label.id, label.name]),
        ),
    ),
);
const statusOptions = computed(() =>
    withAll(
        Object.fromEntries(
            props.options.statuses.map((status) => [status, status]),
        ),
    ),
);

const hasFilters = computed(() => Object.values(state).some((value) => value));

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
            <Button v-if="can.create" as-child>
                <Link :href="create(slug)" data-test="new-affair">
                    <Plus class="size-4" />
                    {{ $t('affairs.index.new') }}
                </Link>
            </Button>
        </div>

        <div
            class="grid gap-3 rounded-lg border p-4 sm:grid-cols-2 lg:grid-cols-6"
        >
            <div class="grid gap-1 lg:col-span-2">
                <Label for="q">{{ $t('common.search') }}</Label>
                <Input
                    id="q"
                    v-model="state.q"
                    type="search"
                    :placeholder="$t('affairs.index.searchPlaceholder')"
                />
            </div>
            <div class="grid gap-1">
                <Label for="topic">{{ $t('affairs.filters.topic') }}</Label>
                <NativeSelect
                    id="topic"
                    v-model="state.topic"
                    :options="topicOptions"
                />
            </div>
            <div class="grid gap-1">
                <Label for="label">{{ $t('affairs.filters.label') }}</Label>
                <NativeSelect
                    id="label"
                    v-model="state.label"
                    :options="labelOptions"
                />
            </div>
            <div class="grid gap-1">
                <Label for="type">{{ $t('affairs.filters.type') }}</Label>
                <NativeSelect
                    id="type"
                    v-model="state.type"
                    :options="withAll(options.types)"
                />
            </div>
            <div class="grid gap-1">
                <Label for="council">{{ $t('affairs.filters.council') }}</Label>
                <NativeSelect
                    id="council"
                    v-model="state.council"
                    :options="withAll(options.councils)"
                />
            </div>
            <div class="grid gap-1 lg:col-span-2">
                <Label for="status">{{ $t('affairs.filters.status') }}</Label>
                <NativeSelect
                    id="status"
                    v-model="state.status"
                    :options="statusOptions"
                />
            </div>
            <div v-if="hasFilters" class="flex items-end">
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
                <li v-for="affair in affairs.data" :key="affair.id">
                    <Link
                        :href="show({ workspace: slug, affair: affair.id })"
                        class="flex flex-col gap-2 p-4 transition-colors hover:bg-muted/50"
                    >
                        <div
                            class="flex flex-wrap items-baseline gap-x-3 gap-y-1"
                        >
                            <span
                                v-if="affair.shortNumber"
                                class="font-mono text-sm text-muted-foreground"
                            >
                                {{ affair.shortNumber }}
                            </span>
                            <span class="font-medium">{{ affair.title }}</span>
                        </div>
                        <div
                            class="flex flex-wrap items-center gap-2 text-xs text-muted-foreground"
                        >
                            <Badge v-if="affair.type" variant="outline">{{
                                affair.type
                            }}</Badge>
                            <span v-if="affair.status">{{
                                affair.status
                            }}</span>
                            <span v-if="!affair.imported"
                                >· {{ $t('affairs.index.manual') }}</span
                            >
                            <LabelBadge
                                v-for="label in affair.labels"
                                :key="label.id"
                                :label="label"
                            />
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
                    </Link>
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

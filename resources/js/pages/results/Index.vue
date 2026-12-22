<script setup lang="ts">
import { Head, Link, router, setLayoutProps, usePage } from '@inertiajs/vue3';
import { FileInput, Search } from '@lucide/vue';
import { reactive, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/composables/useFormat';
import { t } from '@/i18n';
import { show as showAffair } from '@/routes/workspaces/affairs';
import { show as showResult } from '@/routes/workspaces/affairs/results';
import { create, index } from '@/routes/workspaces/results';

/**
 * «Resultate»: every official result of the workspace, newest vote first
 * (D-095).
 */
type ResultRow = {
    id: string;
    title: string;
    council: 'NR' | 'SR';
    votedAt: string | null;
    yes: number | null;
    no: number | null;
    abstain: number | null;
    outcome: 'accepted' | 'rejected' | 'tie';
    affair: { id: string; title: string; shortNumber: string | null };
};

const props = defineProps<{
    results: {
        data: ResultRow[];
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
        total: number;
    };
    filters: { q?: string; council?: string };
    options: { councils: Record<string, string> };
    can: { import: boolean };
}>();

const page = usePage();
const slug = page.props.currentWorkspace?.slug ?? '';

setLayoutProps({
    breadcrumbs: [{ title: t('nav.results'), href: index(slug) }],
});

const filters = reactive({
    q: props.filters.q ?? '',
    council: props.filters.council ?? '',
});

let timer: ReturnType<typeof setTimeout> | undefined;
const apply = () => {
    const query = Object.fromEntries(
        Object.entries(filters).filter(([, value]) => value !== ''),
    );
    router.get(
        index(slug, { query }).url,
        {},
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
};
watch(
    () => filters.q,
    () => {
        clearTimeout(timer);
        timer = setTimeout(apply, 300);
    },
);
watch(() => filters.council, apply);

const councilOptions = () => ({
    '': t('results.list.allCouncils'),
    ...props.options.councils,
});

const outcomeClass = (outcome: ResultRow['outcome']) =>
    outcome === 'accepted'
        ? 'border-emerald-500/60 text-emerald-700 dark:text-emerald-400'
        : outcome === 'rejected'
          ? 'border-red-500/60 text-red-700 dark:text-red-400'
          : '';
</script>

<template>
    <Head :title="$t('results.list.title')" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 md:p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                :title="$t('results.list.title')"
                :description="$t('results.list.description')"
            />
            <Button v-if="can.import" as-child>
                <Link :href="create(slug)" data-test="import-result">
                    <FileInput class="size-4" />
                    {{ $t('results.import.button') }}
                </Link>
            </Button>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <div class="relative min-w-48 flex-1">
                <Search
                    class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    v-model="filters.q"
                    class="pl-8"
                    type="search"
                    :placeholder="$t('results.list.search')"
                    :aria-label="$t('results.list.search')"
                    data-test="results-search"
                />
            </div>
            <NativeSelect
                v-model="filters.council"
                class="w-44"
                :aria-label="$t('results.create.council')"
                :options="councilOptions()"
                data-test="results-council"
            />
        </div>

        <p
            v-if="results.data.length === 0"
            class="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground"
            data-test="no-results"
        >
            {{
                filters.q || filters.council
                    ? $t('results.list.noMatch')
                    : $t('results.list.empty')
            }}
        </p>

        <ul v-else class="divide-y rounded-lg border">
            <li
                v-for="result in results.data"
                :key="result.id"
                class="flex flex-col gap-2 p-3 sm:flex-row sm:items-center sm:gap-4"
                :data-test="`result-${result.id}`"
            >
                <div class="min-w-0 flex-1 space-y-0.5">
                    <Link
                        class="block truncate font-medium hover:underline"
                        :href="
                            showResult({
                                workspace: slug,
                                affair: result.affair.id,
                                result: result.id,
                            })
                        "
                        >{{ result.title }}</Link
                    >
                    <Link
                        class="block truncate text-xs text-muted-foreground hover:underline"
                        :href="
                            showAffair({
                                workspace: slug,
                                affair: result.affair.id,
                            })
                        "
                    >
                        <span v-if="result.affair.shortNumber" class="font-mono"
                            >{{ result.affair.shortNumber }}
                        </span>
                        {{ result.affair.title }}
                    </Link>
                </div>
                <div
                    class="flex shrink-0 flex-wrap items-center gap-x-3 gap-y-1 text-sm"
                >
                    <span class="text-muted-foreground">{{
                        result.council
                    }}</span>
                    <span
                        v-if="result.votedAt"
                        class="text-muted-foreground tabular-nums"
                        >{{ formatDate(result.votedAt) }}</span
                    >
                    <span class="tabular-nums"
                        >{{ result.yes ?? '–' }} : {{ result.no ?? '–' }}</span
                    >
                    <Badge
                        variant="outline"
                        :class="outcomeClass(result.outcome)"
                        >{{ $t(`results.outcomes.${result.outcome}`) }}</Badge
                    >
                </div>
            </li>
        </ul>

        <nav
            v-if="results.last_page > 1"
            class="flex items-center justify-between text-sm"
        >
            <Button
                variant="outline"
                size="sm"
                :disabled="!results.prev_page_url"
                as-child
            >
                <Link
                    v-if="results.prev_page_url"
                    :href="results.prev_page_url"
                    preserve-scroll
                >
                    {{ $t('common.previous') }}
                </Link>
                <span v-else>{{ $t('common.previous') }}</span>
            </Button>
            <span class="text-muted-foreground"
                >{{ results.current_page }} / {{ results.last_page }}</span
            >
            <Button
                variant="outline"
                size="sm"
                :disabled="!results.next_page_url"
                as-child
            >
                <Link
                    v-if="results.next_page_url"
                    :href="results.next_page_url"
                    preserve-scroll
                >
                    {{ $t('common.next') }}
                </Link>
                <span v-else>{{ $t('common.next') }}</span>
            </Button>
        </nav>
    </div>
</template>

<script setup lang="ts">
import { useDebounceFn } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { formatDate } from '@/composables/useFormat';
import { getJson } from '@/lib/http';
import type { ScenarioSourceItem } from '@/types';

/**
 * What a new scenario starts from: scenarios and official results in one
 * list. The server searches (D-084), because a workspace can have thousands.
 */
const props = defineProps<{
    /** Without a search: the closest ones. */
    sources: ScenarioSourceItem[];
    more: boolean;
    searchUrl: (q: string) => string;
}>();
const chosen = defineModel<ScenarioSourceItem | null>({ default: null });

const keyOf = (s: ScenarioSourceItem) => `${s.type}:${s.id}`;

const search = ref('');
const found = ref(props.sources);
const more = ref(props.more);
const searching = ref(false);
const failed = ref(false);

// Only the answer to the latest question counts.
let current = 0;
const ask = useDebounceFn(async (q: string, mine: number) => {
    if (mine !== current) return;
    try {
        const response = await getJson<{
            sources: ScenarioSourceItem[];
            more: boolean;
        }>(props.searchUrl(q));
        if (mine !== current) return;
        found.value = response.sources;
        more.value = response.more;
    } catch {
        if (mine === current) failed.value = true;
    } finally {
        if (mine === current) searching.value = false;
    }
}, 250);

watch(search, (value) => {
    const q = value.trim();
    const mine = ++current;
    failed.value = false;
    searching.value = q !== '';
    if (q === '') {
        found.value = props.sources;
        more.value = props.more;
        return;
    }
    void ask(q, mine);
});

const groups = computed(() => {
    // The chosen one stays visible, whatever the search.
    const list = found.value;
    const all =
        chosen.value &&
        !list.some(
            (s) => keyOf(s) === keyOf(chosen.value as ScenarioSourceItem),
        )
            ? [chosen.value, ...list]
            : list;
    return (['vote', 'affair', 'workspace'] as const)
        .map((scope) => ({
            scope,
            sources: all.filter((s) => s.scope === scope),
        }))
        .filter((group) => group.sources.length > 0);
});

const about = (s: ScenarioSourceItem) =>
    [
        s.vote,
        s.date ? formatDate(s.date) : '',
        s.reference,
        s.scope === 'workspace' ? s.affair : '',
    ]
        .filter(Boolean)
        .join(' · ');
</script>

<template>
    <div class="space-y-2">
        <div class="relative">
            <Input
                v-model="search"
                type="search"
                maxlength="100"
                :placeholder="$t('scenarios.create.search')"
                :aria-label="$t('scenarios.create.search')"
                data-test="source-search"
                @keydown.enter.prevent
            />
            <Spinner
                v-if="searching"
                class="absolute top-2.5 right-9"
                aria-hidden="true"
            />
        </div>
        <p class="text-sm text-muted-foreground empty:hidden" role="status">
            <template v-if="searching">{{
                $t('scenarios.create.searching')
            }}</template>
            <span v-else-if="failed" class="text-destructive">{{
                $t('scenarios.create.failed')
            }}</span>
            <template v-else-if="found.length === 0">{{
                $t('scenarios.create.noMatch')
            }}</template>
        </p>
        <div
            v-if="groups.length"
            class="max-h-96 overflow-y-auto rounded-lg border text-sm"
            :class="{ 'opacity-60': searching }"
            data-test="sources"
        >
            <section v-for="group in groups" :key="group.scope">
                <h2
                    class="sticky top-0 border-b bg-muted px-3 py-1.5 text-xs font-medium text-muted-foreground"
                >
                    {{ $t(`scenarios.create.scopes.${group.scope}`) }}
                </h2>
                <label
                    v-for="s in group.sources"
                    :key="keyOf(s)"
                    class="flex cursor-pointer items-start gap-3 border-b p-3 last:border-b-0 hover:bg-muted/50"
                >
                    <input
                        type="radio"
                        name="source"
                        class="mt-1"
                        :value="keyOf(s)"
                        :checked="chosen !== null && keyOf(chosen) === keyOf(s)"
                        @change="chosen = s"
                    />
                    <span class="min-w-0 flex-1">
                        <span class="block font-medium"
                            >{{ s.name }}{{ s.isMain ? ' ★' : '' }}</span
                        >
                        <span
                            v-if="s.scope !== 'vote'"
                            class="block text-xs text-muted-foreground"
                            >{{ about(s) }}</span
                        >
                    </span>
                    <Badge v-if="s.type === 'result'" variant="secondary">{{
                        $t('scenarios.create.result')
                    }}</Badge>
                </label>
            </section>
        </div>
        <p v-if="more && !searching" class="text-xs text-muted-foreground">
            {{ $t('scenarios.create.more') }}
        </p>
    </div>
</template>

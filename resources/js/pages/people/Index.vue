<script setup lang="ts">
import { Head, Link, setLayoutProps, usePage } from '@inertiajs/vue3';
import { MessageSquare } from '@lucide/vue';
import { computed, reactive } from 'vue';
import Heading from '@/components/Heading.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import type { SearchableOption } from '@/lib/search';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/i18n';
import { index, show } from '@/routes/workspaces/people';

type Row = {
    id: number;
    name: string;
    lastName: string;
    firstName: string;
    council: 'NR' | 'SR';
    canton: string | null;
    parlGroup: { id: number; abbreviation: string; color: string } | null;
    party: string | null;
    portrait: string | null;
    mine: boolean;
    comments: number;
};

const props = defineProps<{ members: Row[] }>();

const page = usePage();
const slug = computed(() => page.props.currentWorkspace?.slug ?? '');
setLayoutProps({
    breadcrumbs: [{ title: t('nav.people'), href: index(slug.value) }],
});

const filter = reactive({
    q: '',
    council: '',
    parlGroup: '',
    canton: '',
    mine: false,
});

// Arrays keep the order (numeric keys would be sorted by key).
const all = (entries: [string, string][]): SearchableOption[] => [
    { value: '', label: t('common.all') },
    ...entries.map(([value, label]) => ({ value, label })),
];
const groups = computed(() =>
    all(
        [
            ...new Map(
                props.members
                    .filter((m) => m.parlGroup)
                    .map((m) => [
                        String(m.parlGroup!.id),
                        m.parlGroup!.abbreviation,
                    ]),
            ).entries(),
        ].sort((a, b) => a[1].localeCompare(b[1])),
    ),
);
const cantons = computed(() =>
    all(
        [
            ...new Set(
                props.members
                    .map((m) => m.canton)
                    .filter((c): c is string => !!c),
            ),
        ]
            .sort()
            .map((c) => [c, c]),
    ),
);

const filtered = computed(() => {
    const q = filter.q.trim().toLowerCase();
    return props.members.filter(
        (m) =>
            (q === '' ||
                m.name.toLowerCase().includes(q) ||
                (m.party ?? '').toLowerCase() === q) &&
            (filter.council === '' || m.council === filter.council) &&
            (filter.parlGroup === '' ||
                String(m.parlGroup?.id) === filter.parlGroup) &&
            (filter.canton === '' || m.canton === filter.canton) &&
            (!filter.mine || m.mine),
    );
});
</script>

<template>
    <Head :title="$t('people.listTitle')" />

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-6 p-4 md:p-6">
        <Heading
            :title="$t('people.listTitle')"
            :description="$t('people.listDescription')"
        />

        <div
            class="grid gap-3 rounded-lg border p-4 sm:grid-cols-2 lg:grid-cols-5"
        >
            <div class="grid gap-1 lg:col-span-2">
                <Label for="p-q">{{ $t('common.search') }}</Label>
                <Input
                    id="p-q"
                    v-model="filter.q"
                    type="search"
                    :placeholder="$t('people.searchPlaceholder')"
                />
            </div>
            <div class="grid gap-1">
                <Label for="p-council">{{
                    $t('affairs.filters.council')
                }}</Label>
                <NativeSelect
                    id="p-council"
                    v-model="filter.council"
                    :options="{ '': $t('common.all'), NR: 'NR', SR: 'SR' }"
                />
            </div>
            <div class="grid gap-1">
                <Label for="p-group">{{ $t('tally.filters.parlGroup') }}</Label>
                <SearchableSelect
                    id="p-group"
                    v-model="filter.parlGroup"
                    :options="groups"
                />
            </div>
            <div class="grid gap-1">
                <Label for="p-canton">{{ $t('tally.filters.canton') }}</Label>
                <SearchableSelect
                    id="p-canton"
                    v-model="filter.canton"
                    :options="cantons"
                />
            </div>
            <label class="flex items-center gap-2 text-sm lg:col-span-5">
                <input v-model="filter.mine" type="checkbox" class="size-4" />
                {{ $t('tally.filters.mine') }}
            </label>
        </div>

        <p class="text-sm text-muted-foreground">
            {{
                $t('people.count', { count: filtered.length }, filtered.length)
            }}
        </p>

        <ul class="divide-y rounded-lg border" data-test="people-list">
            <li v-for="member in filtered" :key="member.id">
                <Link
                    :href="show({ workspace: slug, person: member.id })"
                    class="flex items-center gap-3 p-3 hover:bg-muted/50"
                >
                    <img
                        v-if="member.portrait"
                        :src="member.portrait"
                        alt=""
                        loading="lazy"
                        class="size-9 rounded-full object-cover"
                    />
                    <span
                        v-else
                        class="size-9 rounded-full bg-muted"
                        aria-hidden="true"
                    />
                    <span class="min-w-0 flex-1">
                        <span class="block truncate font-medium"
                            >{{ member.lastName }} {{ member.firstName }}</span
                        >
                        <span
                            class="flex items-center gap-1.5 text-xs text-muted-foreground"
                        >
                            <span
                                class="size-2 rounded-full"
                                :style="{
                                    backgroundColor:
                                        member.parlGroup?.color ?? '#9ca3af',
                                }"
                                aria-hidden="true"
                            />
                            {{
                                [
                                    member.council,
                                    member.canton,
                                    member.parlGroup?.abbreviation,
                                    member.party,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')
                            }}
                        </span>
                    </span>
                    <span
                        v-if="member.mine"
                        class="rounded-full bg-accent px-2 py-0.5 text-xs"
                        >{{ $t('people.mine') }}</span
                    >
                    <span
                        v-if="member.comments"
                        class="flex items-center gap-1 text-xs text-muted-foreground"
                        :title="
                            $t(
                                'people.commentCount',
                                { count: member.comments },
                                member.comments,
                            )
                        "
                    >
                        <MessageSquare class="size-3.5" /> {{ member.comments }}
                    </span>
                </Link>
            </li>
        </ul>
    </div>
</template>

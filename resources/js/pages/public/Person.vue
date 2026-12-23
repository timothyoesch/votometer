<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import InterestsPanel from '@/components/people/InterestsPanel.vue';
import LoadingState from '@/components/public/LoadingState.vue';
import VotometerCta from '@/components/public/VotometerCta.vue';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/composables/useFormat';
import { useLoadingPoll } from '@/composables/useLoadingPoll';
import { show } from '@/routes/public/people';
import type { PersonInterests } from '@/types';

type VoteRow = {
    key: string;
    date: string | null;
    shortNumber: string | null;
    affairTitle: string | null;
    subject: string | null;
    meaningYes: string | null;
    meaningNo: string | null;
    decision: string;
    url: string;
};

/** Public member page (D-109): the official votes of this legislature and the Interessenbindungen. */
const props = defineProps<{
    person: {
        personNumber: number;
        name: string;
        portrait: string | null;
        portraitSource: string | null;
        biographyUrl: string;
        council: string | null;
        councilLabel: string | null;
        canton: string | null;
        parlGroup: string | null;
        party: string | null;
        committees: string[];
    };
    votes:
        | { state: 'loading' | 'throttled' | 'failed' }
        | {
              state: 'ready';
              total: number;
              counts: Record<string, number>;
              filter: string;
              page: number;
              pages: number;
              rows: VoteRow[];
          }
        | null;
    interests: PersonInterests;
}>();

useLoadingPoll(
    computed(() => props.votes?.state === 'loading'),
    ['votes'],
);

const ready = computed(() =>
    props.votes?.state === 'ready' ? props.votes : null,
);
const DECISIONS = ['yes', 'no', 'abstain', 'absent', 'excused'] as const;
const shownDecisions = computed(() =>
    DECISIONS.filter((d) => ready.value?.counts[d]),
);
const go = (query: Record<string, string | number>) =>
    router.get(
        show(props.person.personNumber, { query }).url,
        {},
        { only: ['votes'], preserveScroll: true, preserveState: true },
    );
const decisionClass: Record<string, string> = {
    yes: 'text-emerald-700 dark:text-emerald-400',
    no: 'text-rose-700 dark:text-rose-400',
};
</script>

<template>
    <Head :title="person.name" />

    <div class="space-y-8 py-4">
        <header class="flex flex-wrap items-start gap-4">
            <img
                v-if="person.portrait"
                :src="person.portrait"
                alt=""
                class="size-24 rounded-lg object-cover"
            />
            <div class="space-y-1">
                <h1 class="text-2xl font-semibold tracking-tight">
                    {{ person.name }}
                </h1>
                <p class="text-sm">
                    {{
                        [
                            person.councilLabel,
                            person.canton,
                            person.parlGroup,
                            person.party,
                        ]
                            .filter(Boolean)
                            .join(' · ')
                    }}
                </p>
                <p
                    v-if="person.committees.length"
                    class="text-sm text-muted-foreground"
                >
                    {{ $t('public.person.committees') }}:
                    {{ person.committees.join(', ') }}
                </p>
                <p class="text-xs text-muted-foreground">
                    <a
                        :href="person.biographyUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="underline"
                        >{{ $t('public.person.biography') }}</a
                    >
                    <template v-if="person.portraitSource">
                        ·
                        <a
                            :href="person.portraitSource"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="underline"
                            >{{ $t('tally.portraitCredit') }}</a
                        >
                    </template>
                </p>
            </div>
        </header>

        <section class="space-y-3" data-test="member-votes">
            <h2 class="text-lg font-medium">{{ $t('public.person.votes') }}</h2>
            <p class="text-sm text-muted-foreground">
                {{ $t('public.person.votesHelp') }}
            </p>
            <p v-if="votes === null" class="text-sm text-muted-foreground">
                {{ $t('public.person.noCouncil') }}
            </p>
            <LoadingState v-else-if="!ready" :state="votes.state" />
            <template v-else>
                <div
                    class="flex flex-wrap gap-1 text-sm"
                    role="group"
                    :aria-label="$t('public.person.filter')"
                >
                    <Button
                        size="sm"
                        :variant="ready.filter === '' ? 'secondary' : 'ghost'"
                        @click="go({})"
                        >{{
                            $t('public.person.all', { count: ready.total })
                        }}</Button
                    >
                    <Button
                        v-for="d in shownDecisions"
                        :key="d"
                        size="sm"
                        :variant="ready.filter === d ? 'secondary' : 'ghost'"
                        :data-test="`filter-${d}`"
                        @click="go({ entscheid: d })"
                        >{{ $t(`results.decisions.${d}`) }} ({{
                            ready.counts[d]
                        }})</Button
                    >
                </div>
                <ul class="divide-y rounded-lg border text-sm">
                    <li
                        v-for="row in ready.rows"
                        :key="row.key"
                        class="flex flex-wrap items-baseline gap-x-3 gap-y-0.5 p-3"
                        data-test="member-vote"
                    >
                        <span
                            class="w-24 shrink-0 text-xs text-muted-foreground"
                            >{{ row.date ? formatDate(row.date) : '–' }}</span
                        >
                        <Link
                            :href="row.url"
                            class="min-w-0 flex-1 hover:underline"
                        >
                            <span
                                v-if="row.shortNumber"
                                class="font-mono text-muted-foreground"
                                >{{ row.shortNumber }}</span
                            >
                            {{ row.affairTitle ?? '' }}
                            <span class="block text-xs text-muted-foreground">{{
                                row.subject
                            }}</span>
                        </Link>
                        <span
                            class="font-medium"
                            :class="
                                decisionClass[row.decision] ??
                                'text-muted-foreground'
                            "
                            >{{ $t(`results.decisions.${row.decision}`) }}</span
                        >
                    </li>
                </ul>
                <nav
                    v-if="ready.pages > 1"
                    class="flex items-center gap-2 text-sm"
                    :aria-label="$t('public.person.pages')"
                >
                    <Button
                        size="sm"
                        variant="outline"
                        :disabled="ready.page <= 1"
                        @click="
                            go({
                                entscheid: ready.filter,
                                seite: ready.page - 1,
                            })
                        "
                        >{{ $t('public.person.newer') }}</Button
                    >
                    <span class="text-muted-foreground">{{
                        $t('public.person.page', {
                            page: ready.page,
                            pages: ready.pages,
                        })
                    }}</span>
                    <Button
                        size="sm"
                        variant="outline"
                        :disabled="ready.page >= ready.pages"
                        @click="
                            go({
                                entscheid: ready.filter,
                                seite: ready.page + 1,
                            })
                        "
                        >{{ $t('public.person.older') }}</Button
                    >
                </nav>
                <p class="text-xs text-muted-foreground">
                    {{
                        person.council === 'SR'
                            ? $t('results.sources.openparldata')
                            : $t('results.sources.odata')
                    }}
                </p>
            </template>
        </section>

        <section class="space-y-3">
            <h2 class="text-lg font-medium">
                {{ $t('public.person.interests') }}
            </h2>
            <InterestsPanel :interests="interests" />
        </section>

        <VotometerCta />
    </div>
</template>

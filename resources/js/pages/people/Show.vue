<script setup lang="ts">
import { Head, Link, setLayoutProps, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import CommentSection from '@/components/comments/CommentSection.vue';
import InterestsPanel from '@/components/people/InterestsPanel.vue';
import TaskList from '@/components/tasks/TaskList.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import type { SearchableOption } from '@/lib/search';
import { Badge } from '@/components/ui/badge';
import { Label } from '@/components/ui/label';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { formatDate, formatDateTime } from '@/composables/useFormat';
import { useTabQuery } from '@/composables/useTabQuery';
import { t } from '@/i18n';
import {
    options as affairOptions,
    show as showAffair,
} from '@/routes/workspaces/affairs';
import { show as showResult } from '@/routes/workspaces/affairs/results';
import { show as showVote } from '@/routes/workspaces/affairs/votes';
import { show } from '@/routes/workspaces/people';
import type {
    CommentItem,
    MatchSummary,
    Mentionable,
    OfficialDecision,
    PersonInterests,
    ResultMatch,
    Stance,
    TaskItem,
} from '@/types';

type Hint = {
    affair: { id: string; title: string; shortNumber: string | null };
    vote: {
        id: string;
        title: string;
        council: string;
        plannedDate: string | null;
    };
    stance: Stance;
    forUs: boolean | null;
    shared: string[];
    /** How the member really voted, with an official result. */
    decision: OfficialDecision | null;
    match: ResultMatch | null;
};

const props = defineProps<{
    person: {
        id: number;
        name: string;
        portrait: string | null;
        portraitSource: string | null;
        council: string | null;
        canton: string | null;
        parlGroup: string | null;
        party: string | null;
        committees: string[];
    };
    comments: CommentItem[];
    events: {
        id: number;
        at: string;
        by: string | null;
        old: Stance;
        new: Stance;
        undo: boolean;
        scenario: string | null;
        isMain: boolean;
        vote: { id: string; title: string; council: string } | null;
        affair: {
            id: string;
            title: string;
            shortNumber: string | null;
        } | null;
    }[];
    assessments: Hint[];
    /** Tasks about this member, never Kommission content (D-108). */
    tasks: TaskItem[];
    canCreateTasks: boolean;
    /** Official results without an Entscheid; never rated (D-105). */
    unlinkedResults: {
        id: string;
        title: string;
        council: string;
        votedAt: string | null;
        affair: { id: string; title: string; shortNumber: string | null };
        decision: OfficialDecision;
    }[];
    /** Register and Lobbywatch (D-100). */
    interests: PersonInterests;
    accuracy: MatchSummary;
    owners: { affairId: string; affair: string; name: string }[];
    /** The newest affairs; the select searches the rest on the server. */
    affairs: SearchableOption[];
    mentionable: Mentionable[];
    canComment: boolean;
}>();

const page = usePage();
const slug = computed(() => page.props.currentWorkspace?.slug ?? '');

setLayoutProps({
    breadcrumbs: [
        {
            title: props.person.name,
            href: show({ workspace: slug.value, person: props.person.id }),
        },
    ],
});

const tab = useTabQuery([
    'kommentare',
    'haltungen',
    'aufgaben',
    'interessen',
    'verlauf',
] as const);

// '' = general note about the person, without an affair (D-058).
const affairForComment = ref('');
const stances = computed(() => ({
    yes: t('tally.stances.yes'),
    lean_yes: t('tally.stances.lean_yes'),
    abstain: t('tally.stances.abstain'),
    lean_no: t('tally.stances.lean_no'),
    no: t('tally.stances.no'),
    absent: t('tally.stances.absent'),
    unknown: t('tally.stances.unknown'),
}));
const channels = computed(() => ({
    conversation: t('comments.channels.conversation'),
    phone: t('comments.channels.phone'),
    email: t('comments.channels.email'),
    lobby: t('comments.channels.lobby'),
    event: t('comments.channels.event'),
    other: t('comments.channels.other'),
}));
</script>

<template>
    <Head :title="person.name" />

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-6 p-4 md:p-6">
        <header class="flex flex-wrap items-start gap-4">
            <figure v-if="person.portrait" class="shrink-0">
                <img
                    :src="person.portrait"
                    alt=""
                    class="size-24 rounded-lg object-cover"
                />
                <figcaption class="mt-1 text-[11px] text-muted-foreground">
                    <a
                        :href="person.portraitSource ?? undefined"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="hover:underline"
                        >{{ $t('tally.portraitCredit') }}</a
                    >
                </figcaption>
            </figure>
            <div class="min-w-0 space-y-1">
                <h1 class="text-xl font-semibold tracking-tight">
                    {{ person.name }}
                </h1>
                <p class="text-sm text-muted-foreground">
                    {{
                        [
                            person.council,
                            person.canton,
                            person.parlGroup,
                            person.party,
                        ]
                            .filter(Boolean)
                            .join(' · ')
                    }}
                </p>
                <div
                    v-if="person.committees.length"
                    class="flex flex-wrap gap-1"
                >
                    <Badge
                        v-for="committee in person.committees"
                        :key="committee"
                        variant="outline"
                        >{{ committee }}</Badge
                    >
                </div>
                <p v-if="owners.length" class="text-sm">
                    {{ $t('people.owners') }}:
                    <template v-for="(owner, i) in owners" :key="i">
                        <Link
                            :href="
                                showAffair({
                                    workspace: slug,
                                    affair: owner.affairId,
                                })
                            "
                            class="hover:underline"
                            >{{ owner.affair }}</Link
                        >: {{ owner.name
                        }}<template v-if="i < owners.length - 1">, </template>
                    </template>
                </p>
            </div>
        </header>

        <Tabs v-model="tab" :unmount-on-hide="false">
            <TabsList :aria-label="$t('people.tabs.label')">
                <TabsTrigger value="kommentare">
                    {{ $t('people.tabs.comments') }}
                    <span class="text-xs text-muted-foreground tabular-nums">{{
                        comments.length
                    }}</span>
                </TabsTrigger>
                <TabsTrigger value="haltungen">
                    {{ $t('people.tabs.assessments') }}
                    <span class="text-xs text-muted-foreground tabular-nums">{{
                        assessments.length + unlinkedResults.length
                    }}</span>
                </TabsTrigger>
                <TabsTrigger value="aufgaben" data-test="tab-tasks">
                    {{ $t('tasks.tab') }}
                    <span class="text-xs text-muted-foreground tabular-nums">{{
                        tasks.filter((t) => !t.done).length
                    }}</span>
                </TabsTrigger>
                <TabsTrigger value="interessen">
                    {{ $t('people.tabs.interests') }}
                    <span class="text-xs text-muted-foreground tabular-nums">{{
                        interests.register.items.length
                    }}</span>
                </TabsTrigger>
                <TabsTrigger value="verlauf">
                    {{ $t('people.tabs.history') }}
                    <span class="text-xs text-muted-foreground tabular-nums">{{
                        events.length
                    }}</span>
                </TabsTrigger>
            </TabsList>

            <TabsContent value="kommentare">
                <CommentSection
                    :title="$t('people.comments')"
                    :description="$t('people.commentsHelp')"
                    :comments="comments"
                    :workspace="slug"
                    :affair-id="affairForComment || null"
                    :subject="{ type: 'person', id: String(person.id) }"
                    :mentionable="mentionable"
                    :can-comment="canComment"
                    allow-contact-log
                    :channels="channels"
                    :stances="stances"
                    show-affair
                    :reload-only="['comments']"
                >
                    <template #composer-extra>
                        <div class="grid gap-1 sm:max-w-md">
                            <Label for="comment-affair">{{
                                $t('people.commentAffair')
                            }}</Label>
                            <SearchableSelect
                                id="comment-affair"
                                v-model="affairForComment"
                                :options="[
                                    {
                                        value: '',
                                        label: $t('people.generalNote'),
                                    },
                                    ...affairs,
                                ]"
                                :search-url="
                                    (q) =>
                                        affairOptions.url(slug, {
                                            query: { q },
                                        })
                                "
                            />
                        </div>
                    </template>
                </CommentSection>
            </TabsContent>

            <TabsContent value="aufgaben">
                <TaskList
                    :workspace="slug"
                    :tasks="tasks"
                    :assignees="mentionable"
                    :can-create="canCreateTasks"
                    :context="{ person: { id: person.id, label: person.name } }"
                    :hide="['person']"
                    :reload-only="['tasks']"
                />
            </TabsContent>

            <TabsContent value="interessen">
                <InterestsPanel :interests="interests" />
            </TabsContent>

            <TabsContent value="haltungen" class="space-y-3">
                <p class="text-sm text-muted-foreground">
                    {{ $t('people.assessmentsHelp') }}
                </p>
                <p
                    v-if="accuracy.accuracy !== null"
                    class="text-sm"
                    data-test="person-accuracy"
                >
                    <strong
                        >{{ $t('results.accuracy') }}:
                        {{ accuracy.accuracy }} %</strong
                    >
                    {{
                        $t('results.person', {
                            hits: accuracy.hits,
                            rated: accuracy.rated,
                        })
                    }}
                    <template v-if="accuracy.surprises > 0">{{
                        $t(
                            'results.surpriseCount',
                            { count: accuracy.surprises },
                            accuracy.surprises,
                        )
                    }}</template>
                </p>
                <p
                    v-if="assessments.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    {{ $t('people.noAssessments') }}
                </p>
                <ul v-else class="divide-y rounded-lg border text-sm">
                    <li
                        v-for="hint in assessments"
                        :key="hint.vote.id"
                        class="flex flex-wrap items-center gap-2 p-3"
                    >
                        <Link
                            :href="
                                showVote({
                                    workspace: slug,
                                    affair: hint.affair.id,
                                    vote: hint.vote.id,
                                })
                            "
                            class="min-w-0 flex-1 hover:underline"
                        >
                            <span
                                v-if="hint.affair.shortNumber"
                                class="font-mono text-muted-foreground"
                                >{{ hint.affair.shortNumber }}</span
                            >
                            {{ hint.affair.title }}
                            <span class="text-muted-foreground"
                                >· {{ hint.vote.council }} – {{ hint.vote.title
                                }}<template v-if="hint.vote.plannedDate"
                                    >,
                                    {{
                                        formatDate(hint.vote.plannedDate)
                                    }}</template
                                ></span
                            >
                        </Link>
                        <span
                            class="rounded-full px-2 py-0.5 text-xs"
                            :class="
                                hint.forUs === true
                                    ? 'bg-emerald-100 text-emerald-900'
                                    : hint.forUs === false
                                      ? 'bg-rose-100 text-rose-900'
                                      : 'bg-muted'
                            "
                        >
                            {{ $t(`tally.stances.${hint.stance}`)
                            }}<template v-if="hint.forUs !== null">
                                ·
                                {{
                                    hint.forUs
                                        ? $t('people.forUs')
                                        : $t('people.againstUs')
                                }}</template
                            >
                        </span>
                        <span
                            v-if="hint.decision"
                            class="rounded-full border px-2 py-0.5 text-xs"
                            :class="{
                                'border-rose-400 font-medium text-rose-700 dark:text-rose-400':
                                    hint.match === 'surprise',
                            }"
                            data-test="decision"
                            >{{ $t('results.voted') }}:
                            {{ $t(`results.decisions.${hint.decision}`)
                            }}<template v-if="hint.match === 'surprise'">
                                · {{ $t('results.match.surprise') }}</template
                            ></span
                        >
                    </li>
                </ul>

                <section
                    v-if="unlinkedResults.length"
                    class="space-y-2 pt-3"
                    data-test="unlinked-results"
                >
                    <h3 class="text-sm font-medium">
                        {{ $t('people.unlinkedResults') }}
                    </h3>
                    <p class="text-sm text-muted-foreground">
                        {{ $t('people.unlinkedResultsHelp') }}
                    </p>
                    <ul class="divide-y rounded-lg border text-sm">
                        <li
                            v-for="result in unlinkedResults"
                            :key="result.id"
                            class="flex flex-wrap items-center gap-2 p-3"
                        >
                            <Link
                                :href="
                                    showResult({
                                        workspace: slug,
                                        affair: result.affair.id,
                                        result: result.id,
                                    })
                                "
                                class="min-w-0 flex-1 hover:underline"
                            >
                                <span
                                    v-if="result.affair.shortNumber"
                                    class="font-mono text-muted-foreground"
                                    >{{ result.affair.shortNumber }}</span
                                >
                                {{ result.affair.title }}
                                <span class="text-muted-foreground"
                                    >· {{ result.council }} – {{ result.title
                                    }}<template v-if="result.votedAt"
                                        >,
                                        {{
                                            formatDate(result.votedAt)
                                        }}</template
                                    ></span
                                >
                            </Link>
                            <span
                                class="rounded-full border px-2 py-0.5 text-xs"
                                data-test="decision"
                                >{{ $t('results.voted') }}:
                                {{
                                    $t(`results.decisions.${result.decision}`)
                                }}</span
                            >
                        </li>
                    </ul>
                </section>
            </TabsContent>

            <TabsContent value="verlauf" class="space-y-3">
                <p class="text-sm text-muted-foreground">
                    {{ $t('people.historyHelp') }}
                </p>
                <p
                    v-if="events.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    {{ $t('people.noHistory') }}
                </p>
                <ol v-else class="space-y-2 text-sm" data-test="person-history">
                    <li
                        v-for="event in events"
                        :key="event.id"
                        class="flex flex-wrap items-center gap-2"
                    >
                        <span
                            class="w-36 shrink-0 text-xs text-muted-foreground"
                            >{{ formatDateTime(event.at) }}</span
                        >
                        <!-- Neutral: whether a stance is «for us» depends on each vote's position. -->
                        <span
                            >{{ $t(`tally.stances.${event.old}`) }} →
                            <strong>{{
                                $t(`tally.stances.${event.new}`)
                            }}</strong></span
                        >
                        <span
                            v-if="event.affair && event.vote"
                            class="text-muted-foreground"
                        >
                            <Link
                                :href="
                                    showVote({
                                        workspace: slug,
                                        affair: event.affair.id,
                                        vote: event.vote.id,
                                    })
                                "
                                class="hover:underline"
                            >
                                {{
                                    event.affair.shortNumber ??
                                    event.affair.title
                                }}
                                · {{ event.vote.council }} –
                                {{ event.vote.title }}
                            </Link>
                            <template v-if="!event.isMain">
                                ({{ event.scenario }})</template
                            >
                        </span>
                        <span class="text-xs text-muted-foreground"
                            >{{ event.by
                            }}<template v-if="event.undo">
                                · {{ $t('tally.undo') }}</template
                            ></span
                        >
                    </li>
                </ol>
            </TabsContent>
        </Tabs>
    </div>
</template>

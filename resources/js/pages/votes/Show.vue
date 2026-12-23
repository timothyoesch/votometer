<script setup lang="ts">
import { Head, Link, router, setLayoutProps, usePage } from '@inertiajs/vue3';
import {
    ListTodo,
    MessageSquare,
    Pencil,
    Printer,
    Undo2,
    Users,
} from '@lucide/vue';
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue';
import NativeSelect from '@/components/NativeSelect.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import { labelOf } from '@/lib/search';
import type { SearchableOption } from '@/lib/search';
import GroupedView from '@/components/tally/GroupedView.vue';
import type { Group } from '@/components/tally/GroupedView.vue';
import HemicycleView from '@/components/tally/HemicycleView.vue';
import ListView from '@/components/tally/ListView.vue';
import MemberDialog from '@/components/tally/MemberDialog.vue';
import CommentSection from '@/components/comments/CommentSection.vue';
import ScenarioBar from '@/components/tally/ScenarioBar.vue';
import ResultPanel from '@/components/tally/ResultPanel.vue';
import ResultView from '@/components/tally/ResultView.vue';
import TallyHeadline from '@/components/tally/TallyHeadline.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Label } from '@/components/ui/label';
import { useAffairRoutes } from '@/composables/useAffairRoutes';
import { formatDate } from '@/composables/useFormat';
import { provideCommentContext } from '@/composables/useCommentContext';
import { useMemberFilter } from '@/composables/useMemberFilter';
import VoteBadges from '@/components/tally/VoteBadges.vue';
import CommitteePanel from '@/components/tally/CommitteePanel.vue';
import TaskList from '@/components/tasks/TaskList.vue';
import { print as printRoute } from '@/routes/workspaces/affairs/votes';
import { provideChairVotes } from '@/composables/useTallyMode';
import { useScenario } from '@/composables/useScenario';
import { STANCE_KEYS, nextStance } from '@/composables/useStanceStyle';
import { t } from '@/i18n';
import type { Stance, Tally } from '@/lib/tally';
import {
    index as affairsIndex,
    hints as hintsRoute,
} from '@/routes/workspaces/affairs';
import { update as ownersRoute } from '@/routes/workspaces/affairs/owners';
import { show as personRoute } from '@/routes/workspaces/people';
import { edit as editVote } from '@/routes/workspaces/affairs/votes';
import type {
    AssessmentPatch,
    AssessmentState,
    CommentItem,
    Member,
    Mentionable,
    OfficialResult,
    CommitteeResult,
    CommitteeRoster,
    TaskItem,
    ResultItem,
    ScenarioDetail,
    ScenarioPermissions,
    ScenarioSummary,
    SeatMap,
    TallyOptions,
    VoteItem,
} from '@/types';

const props = defineProps<{
    affair: { id: string; title: string; shortNumber: string | null };
    vote: VoteItem;
    scenario: ScenarioDetail;
    scenarios: ScenarioSummary[];
    members: Member[];
    assessments: AssessmentState[];
    tally: Tally;
    /** The official result, once linked: the scenarios are frozen then. */
    result: OfficialResult | null;
    /** Results of the affair in this council, to link one. */
    results: ResultItem[];
    seatMap: SeatMap | null;
    /** A Kommissions-Entscheid (D-106); null for a council and for guests. */
    committeeRoster: CommitteeRoster | null;
    /** Its official totals: the scenarios are frozen then. */
    committeeResult: CommitteeResult | null;
    committees: { id: number; name: string; title: string }[];
    options: TallyOptions;
    can: ScenarioPermissions;
    comments: CommentItem[];
    personNotes: CommentItem[];
    mentionable: Mentionable[];
    owners: Record<string, number[]>;
    workspaceMembers: Mentionable[];
    /** null: a guest */
    me: number | null;
    /** Tasks of this Entscheid and of the Geschäft without one (D-108). */
    tasks: TaskItem[];
}>();

const page = usePage();
const routes = useAffairRoutes();
const slug = computed(() => page.props.currentWorkspace?.slug ?? '');
const params = computed(() => ({
    workspace: slug.value,
    affair: props.affair.id,
    vote: props.vote.id,
}));

// Guests have no list of affairs: their trail starts at their affair.
setLayoutProps({
    breadcrumbs: [
        ...(routes.isGuest
            ? []
            : [{ title: t('nav.affairs'), href: affairsIndex(slug.value) }]),
        {
            title: props.affair.shortNumber ?? props.affair.title,
            href: routes.affair({
                workspace: slug.value,
                affair: props.affair.id,
            }),
        },
        {
            title: `${props.vote.council} – ${props.vote.title}`,
            href: routes.vote(params.value),
        },
    ],
});

// Comments written here belong to this Entscheid (D-103).
provideCommentContext({
    voteId: props.vote.id,
    committee: props.vote.committee !== null,
});

// A Kommission: the chair votes and breaks a tie (D-106).
provideChairVotes(props.tally.chair_votes);
const frozen = computed(
    () => props.result !== null || props.committeeResult !== null,
);

const scenario = useScenario({
    scenarioId: props.scenario.id,
    members: props.members,
    assessments: props.assessments,
    size: props.tally.size,
    rule: props.vote.majorityRule,
    ourPosition: props.vote.ourPosition,
    chairVotes: props.tally.chair_votes,
    updateUrl: routes.assess({ ...params.value, scenario: props.scenario.id }),
    undoUrl: routes.undo({ ...params.value, scenario: props.scenario.id }),
    guestId: page.props.guest?.id ?? null,
});
// Fresh assessments from the server (any reload of this scenario) replace
// the local state; switching to another scenario reloads the page (ScenarioBar).
watch(
    () => props.assessments,
    (rows) => scenario.reset(rows),
);
const assessmentOf = (id: number) => scenario.assessments.get(id);
const canAssess = computed(() => props.can.assess && !props.scenario.locked);

// --- Views (remembered per browser) ---------------------------------------
type View = 'result' | 'list' | 'groups' | 'stance' | 'cantons' | 'hemicycle';
const ALL_VIEWS: View[] = ['list', 'groups', 'stance', 'cantons', 'hemicycle'];
// No seating chart for a Kommission (D-106).
const VIEWS = props.seatMap
    ? ALL_VIEWS
    : ALL_VIEWS.filter((v) => v !== 'hemicycle');
const views = computed<View[]>(() =>
    props.result ? ['result', ...VIEWS] : VIEWS,
);
const storedView = (() => {
    try {
        return localStorage.getItem('votometer.tallyView') as View | null;
    } catch {
        return null;
    }
})();
const usualView: View =
    storedView && VIEWS.includes(storedView) ? storedView : 'list';
// With a result, the comparison comes first; it is not remembered.
const view = ref<View>(props.result ? 'result' : usualView);
watch(
    () => props.result !== null,
    (hasResult) => (view.value = hasResult ? 'result' : usualView),
);
const showScenario = (id: string) => {
    const at = { ...params.value, scenario: id };
    router.visit(
        props.scenarios.find((s) => s.id === id)?.isMain
            ? routes.vote(params.value)
            : routes.scenario(at),
        { preserveState: false },
    );
};
watch(view, (v) => {
    if (v === 'result') return;
    try {
        localStorage.setItem('votometer.tallyView', v);
    } catch {
        // Private mode: not remembered.
    }
});

// --- Filters and selection -------------------------------------------------
const {
    filter,
    filtered,
    active: filterActive,
    reset: resetFilter,
} = useMemberFilter(
    () => props.members,
    scenario.stanceOf,
    (id) => props.me !== null && (props.owners[id] ?? []).includes(props.me),
);
const visible = computed(() => new Set(filtered.value.map((m) => m.id)));
const selected = reactive(new Set<number>());
const toggle = (id: number) =>
    selected.has(id) ? selected.delete(id) : selected.add(id);
const select = (ids: number[]) => ids.forEach((id) => selected.add(id));
const clearSelection = () => selected.clear();

const uniq = <T>(values: (T | null)[]) => [
    ...new Set(values.filter((v): v is T => v !== null)),
];
/** Every parl group once: each member has its own copy of the object. */
const uniqueById = <T extends { id: number }>(values: (T | null)[]) => [
    ...new Map(
        values.filter((v): v is T => v !== null).map((v) => [v.id, v]),
    ).values(),
];
// Arrays keep their order; objects with numeric keys would be sorted by key.
const byLabel = (a: SearchableOption, b: SearchableOption) =>
    a.label.localeCompare(b.label, 'de-CH');
const filterOptions = computed(() => ({
    parlGroups: uniqueById(props.members.map((m) => m.parlGroup))
        .map((g) => ({ value: String(g.id), label: g.abbreviation }))
        .sort(byLabel),
    parties: uniq(props.members.map((m) => m.party))
        .map((p) => ({ value: p, label: p }))
        .sort(byLabel),
    cantons: uniq(props.members.map((m) => m.canton))
        .map((c) => ({ value: c, label: c }))
        .sort(byLabel),
    committees: props.committees.map((c) => ({
        value: String(c.id),
        label: c.name,
        description: c.title !== c.name ? c.title : undefined,
    })),
    languages: {
        ...props.options.languages,
        '-': t('tally.filters.languageUnknown'),
    },
    genders: { f: t('tally.filters.female'), m: t('tally.filters.male') },
    stances: props.options.stances,
}));
const all = (options: Record<string, string>) => ({
    '': t('common.all'),
    ...options,
});
const allOf = (options: SearchableOption[]): SearchableOption[] => [
    { value: '', label: t('common.all') },
    ...options,
];

// --- Changes -----------------------------------------------------------------
const cycle = (id: number) =>
    canAssess.value &&
    scenario.apply([
        { person_id: id, stance: nextStance(scenario.stanceOf(id)) },
    ]);
const setStance = (ids: number[], stance: Stance, label?: string) =>
    canAssess.value &&
    scenario.apply(
        ids.map((id) => ({ person_id: id, stance })),
        label,
    );
const setSelection = async (stance: Stance) => {
    if (
        await setStance(
            [...selected],
            stance,
            t('tally.selection.applied', {
                count: selected.size,
                stance: props.options.stances[stance],
            }),
        )
    ) {
        clearSelection();
    }
};

// --- Fraktion line ---------------------------------------------------------
const lineOpen = ref(false);
const line = reactive({
    parlGroup: '',
    stance: 'yes' as Stance,
    onlyUnknown: true,
});
const applyLine = async () => {
    const ids = props.members
        .filter(
            (m) =>
                String(m.parlGroup?.id) === line.parlGroup &&
                (!line.onlyUnknown || scenario.stanceOf(m.id) === 'unknown'),
        )
        .map((m) => m.id);
    const group = labelOf(filterOptions.value.parlGroups, line.parlGroup);
    if (
        await scenario.apply(
            ids.map((id) => ({
                person_id: id,
                stance: line.stance,
                source: 'fraktion',
            })),
            t('tally.line.applied', { count: ids.length, group }),
        )
    ) {
        lineOpen.value = false;
    }
};

// --- Comments on the vote or on the scenario shown --------------------------
const commentSubject = ref<'vote' | 'scenario'>('vote');
const commentFilter = ref<'all' | 'vote' | 'scenario' | 'person'>('all');
const commentSection = ref<InstanceType<typeof CommentSection> | null>(null);

// Side panel (D-062): the tally stays visible and usable next to it. Its
// state lives in the URL hash, so #diskussion opens it.
const discussionOpen = ref(false);
const tasksOpen = ref(false);
// The Entscheid as a link for new tasks (D-108).
const taskContext = computed(() => ({
    affair: {
        id: props.affair.id,
        label: `${props.affair.shortNumber ?? ''} ${props.affair.title}`.trim(),
    },
    vote: {
        id: props.vote.id,
        label: `${props.vote.council} – ${props.vote.title}`,
    },
}));
onMounted(() => {
    if (window.location.hash === '#diskussion') discussionOpen.value = true;
});
watch(discussionOpen, (open) => {
    const url = new URL(window.location.href);
    url.hash = open ? 'diskussion' : '';
    window.history.replaceState(window.history.state, '', url);
});

// «Kommentieren» in the scenario menu: open the panel and the form, with the
// scenario preselected.
const commentOn = async (subject: 'vote' | 'scenario') => {
    commentSubject.value = subject;
    discussionOpen.value = true;
    await nextTick();
    await nextTick();
    commentSection.value?.open();
};

const matches = (
    comment: CommentItem,
    filter: 'all' | 'vote' | 'scenario' | 'person',
) =>
    filter === 'all' ||
    (filter === 'scenario'
        ? comment.subject.type === 'scenario' &&
          comment.subject.id === props.scenario.id
        : comment.subject.type === filter);
const countFor = (filter: 'all' | 'vote' | 'scenario' | 'person') =>
    props.comments.filter((c) => matches(c, filter)).length;
const filteredComments = computed(() =>
    props.comments.filter((c) => matches(c, commentFilter.value)),
);

// --- Member dialog -----------------------------------------------------------
const openId = ref<number | null>(null);
const openMember = computed(
    () => props.members.find((m) => m.id === openId.value) ?? null,
);
const saveMember = async (patch: AssessmentPatch) => {
    if (await scenario.apply([patch])) openId.value = null;
};

// --- Grouped views -----------------------------------------------------------
const byKey = (
    key: (m: Member) => string,
    title: (k: string, ms: Member[]) => Partial<Group>,
) => {
    const map = new Map<string, Member[]>();
    for (const m of filtered.value)
        map.set(key(m), [...(map.get(key(m)) ?? []), m]);
    return [...map.entries()].map(([k, ms]) => ({
        key: k,
        title: k,
        members: ms.sort((a, b) =>
            a.lastName.localeCompare(b.lastName, 'de-CH'),
        ),
        ...title(k, ms),
    }));
};
const groupColumns = computed<Group[]>(() =>
    byKey(
        (m) => m.parlGroup?.abbreviation ?? '–',
        (_, ms) => ({
            title: ms[0].parlGroup?.abbreviation ?? '–',
            subtitle: ms[0].parlGroup?.name,
            color: ms[0].parlGroup?.color,
        }),
    ).sort((a, b) => b.members.length - a.members.length),
);
const stanceColumns = computed<Group[]>(() =>
    STANCE_KEYS.map((stance) => ({
        key: stance,
        title: props.options.stances[stance],
        dropStance: stance,
        members: filtered.value
            .filter((m) => scenario.stanceOf(m.id) === stance)
            .sort((a, b) => a.lastName.localeCompare(b.lastName, 'de-CH')),
    })),
);
const cantonColumns = computed<Group[]>(() =>
    byKey(
        (m) => m.canton ?? '–',
        () => ({}),
    ).sort((a, b) => a.key.localeCompare(b.key)),
);
</script>

<template>
    <Head :title="`${vote.council}: ${vote.title}`" />

    <!-- With the discussion open, wide screens make room so the tally stays visible. -->
    <div
        class="mx-auto flex w-full max-w-7xl flex-col gap-4 p-4 transition-[padding] md:p-6"
        :class="{ 'xl:pr-[34rem]': discussionOpen }"
    >
        <!-- Header -->
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 space-y-1">
                <p class="text-sm text-muted-foreground">
                    <Link
                        :href="
                            routes.affair({
                                workspace: slug,
                                affair: affair.id,
                            })
                        "
                        class="hover:underline"
                    >
                        <span v-if="affair.shortNumber" class="font-mono">{{
                            affair.shortNumber
                        }}</span>
                        {{ affair.title }}
                    </Link>
                </p>
                <h1
                    class="flex flex-wrap items-center gap-2 text-xl font-semibold tracking-tight"
                >
                    <Badge>{{ vote.council }}</Badge> {{ vote.title }}
                    <VoteBadges :vote="vote" />
                </h1>
                <p
                    v-if="vote.type === 'antrag'"
                    class="text-sm"
                    data-test="antrag-info"
                >
                    <template v-if="vote.author">{{
                        $t('affairs.votes.antragBy', {
                            author: vote.author.name,
                        })
                    }}</template
                    ><template v-else>{{ vote.typeLabel }}</template
                    ><template v-if="vote.submittedOn"
                        >,
                        {{
                            $t('affairs.votes.submittedOn', {
                                date: formatDate(vote.submittedOn),
                            })
                        }}</template
                    >
                </p>
                <p class="text-sm text-muted-foreground">
                    {{
                        $t('tally.header.position', {
                            position: $t(`tally.stances.${vote.ourPosition}`),
                        })
                    }}
                    · {{ vote.majorityRuleLabel }} ·
                    <template v-if="vote.plannedDate"
                        >{{ formatDate(vote.plannedDate) }} ·
                    </template>
                    {{
                        $t(
                            vote.committee
                                ? 'tally.header.committeeRoster'
                                : 'tally.header.roster',
                            { date: formatDate(vote.rosterDate) },
                        )
                    }}
                </p>
            </div>
            <div class="flex items-center gap-2">
                <span
                    v-if="scenario.viewers.value.length > 1"
                    class="flex items-center gap-1 text-xs text-muted-foreground"
                    :title="
                        scenario.viewers.value.map((v) => v.name).join(', ')
                    "
                    data-test="viewers"
                >
                    <Users class="size-4" />
                    {{
                        $t(
                            'tally.viewers',
                            { count: scenario.viewers.value.length - 1 },
                            scenario.viewers.value.length - 1,
                        )
                    }}
                </span>
                <Button
                    v-if="canAssess && scenario.history.value.length"
                    variant="outline"
                    size="sm"
                    data-test="undo"
                    @click="scenario.undo()"
                >
                    <Undo2 class="size-4" />{{ $t('tally.undo') }}
                </Button>
                <Button
                    v-if="!routes.isGuest"
                    variant="outline"
                    size="sm"
                    :aria-pressed="tasksOpen"
                    data-test="open-tasks"
                    @click="tasksOpen = !tasksOpen"
                >
                    <ListTodo class="size-4" />
                    {{ $t('tasks.tab') }}
                    <span class="text-xs text-muted-foreground tabular-nums">{{
                        tasks.filter((t) => !t.done).length
                    }}</span>
                </Button>
                <Button
                    v-if="!routes.isGuest"
                    variant="ghost"
                    size="icon"
                    as-child
                    :aria-label="$t('print.button')"
                    :title="$t('print.button')"
                >
                    <a
                        :href="
                            printRoute(params, {
                                query: { scenario: props.scenario.id },
                            }).url
                        "
                        target="_blank"
                        rel="noopener"
                        data-test="print"
                        ><Printer class="size-4"
                    /></a>
                </Button>
                <Button
                    variant="outline"
                    size="sm"
                    :aria-pressed="discussionOpen"
                    data-test="open-discussion"
                    @click="discussionOpen = !discussionOpen"
                >
                    <MessageSquare class="size-4" />
                    {{ $t('comments.discussion') }}
                    <span class="text-xs text-muted-foreground tabular-nums">{{
                        comments.length
                    }}</span>
                </Button>
                <Button
                    v-if="!routes.isGuest"
                    variant="ghost"
                    size="icon"
                    as-child
                    :aria-label="$t('common.edit')"
                    :title="$t('common.edit')"
                >
                    <Link :href="editVote(params)"
                        ><Pencil class="size-4"
                    /></Link>
                </Button>
            </div>
        </header>

        <p
            v-if="vote.status === 'zurueckgezogen'"
            class="rounded-lg border bg-muted/50 p-3 text-sm"
            data-test="vote-withdrawn"
        >
            {{ $t('affairs.votes.withdrawnHelp') }}
        </p>

        <details
            v-if="vote.textHtml"
            class="rounded-lg border p-3 text-sm"
            data-test="antrag-text"
        >
            <summary class="cursor-pointer font-medium">
                {{ $t('affairs.votes.antragText') }}
            </summary>
            <!-- eslint-disable-next-line vue/no-v-html -- rendered on the server from checked JSON (D-055) -->
            <div class="prose-comment mt-2" v-html="vote.textHtml" />
        </details>

        <p
            v-if="scenario.lastRemoteChange.value"
            class="sr-only"
            aria-live="polite"
        >
            {{
                $t('tally.remoteChange', {
                    name: scenario.lastRemoteChange.value.by ?? '?',
                    count: scenario.lastRemoteChange.value.count,
                })
            }}
        </p>

        <ScenarioBar
            :params="params"
            :scenario="props.scenario"
            :scenarios="scenarios"
            :can="can"
            :frozen="frozen"
            @comment="commentOn('scenario')"
        />

        <CommitteePanel
            v-if="committeeRoster"
            :params="params"
            :vote="vote"
            :roster="committeeRoster"
            :members="members"
            :result="committeeResult"
            :can-enter-result="can.enterCommitteeResult ?? false"
        />
        <ResultPanel
            v-else
            :params="params"
            :vote="vote"
            :result="result"
            :results="results"
            :scenario-id="props.scenario.id"
            :can-link="can.linkResult"
            @scenario="showScenario"
        />

        <TallyHeadline :tally="scenario.tally.value" />

        <!-- View switcher -->
        <nav
            class="flex flex-wrap gap-1 rounded-lg bg-muted p-1"
            :aria-label="$t('tally.views.label')"
        >
            <button
                v-for="v in views"
                :key="v"
                type="button"
                class="rounded-md px-3 py-1.5 text-sm"
                :class="
                    view === v
                        ? 'bg-background shadow-xs'
                        : 'text-muted-foreground hover:text-foreground'
                "
                :aria-pressed="view === v"
                :data-test="`view-${v}`"
                @click="view = v"
            >
                {{ $t(`tally.views.${v}`) }}
            </button>
        </nav>

        <!-- Filters -->
        <details
            v-if="view !== 'result'"
            class="rounded-lg border p-3"
            :open="filterActive"
        >
            <summary class="cursor-pointer text-sm font-medium">
                {{ $t('tally.filters.heading') }}
                <span
                    v-if="filterActive"
                    class="ml-2 text-xs font-normal text-muted-foreground"
                >
                    {{
                        $t('tally.filters.matching', {
                            count: filtered.length,
                            total: members.length,
                        })
                    }}
                </span>
            </summary>
            <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div class="grid gap-1 lg:col-span-2">
                    <Label for="f-q">{{ $t('common.search') }}</Label>
                    <Input
                        id="f-q"
                        v-model="filter.q"
                        type="search"
                        :placeholder="$t('tally.filters.searchPlaceholder')"
                    />
                </div>
                <div class="grid gap-1">
                    <Label for="f-group">{{
                        $t('tally.filters.parlGroup')
                    }}</Label
                    ><SearchableSelect
                        id="f-group"
                        v-model="filter.parlGroup"
                        :options="allOf(filterOptions.parlGroups)"
                    />
                </div>
                <div class="grid gap-1">
                    <Label for="f-party">{{ $t('tally.filters.party') }}</Label
                    ><SearchableSelect
                        id="f-party"
                        v-model="filter.party"
                        :options="allOf(filterOptions.parties)"
                    />
                </div>
                <div class="grid gap-1">
                    <Label for="f-canton">{{
                        $t('tally.filters.canton')
                    }}</Label
                    ><SearchableSelect
                        id="f-canton"
                        v-model="filter.canton"
                        :options="allOf(filterOptions.cantons)"
                    />
                </div>
                <div class="grid gap-1">
                    <Label for="f-committee">{{
                        $t('tally.filters.committee')
                    }}</Label
                    ><SearchableSelect
                        id="f-committee"
                        v-model="filter.committee"
                        :options="allOf(filterOptions.committees)"
                    />
                </div>
                <div class="grid gap-1">
                    <Label for="f-language">{{
                        $t('tally.filters.language')
                    }}</Label
                    ><NativeSelect
                        id="f-language"
                        v-model="filter.language"
                        :options="all(filterOptions.languages)"
                    />
                </div>
                <div class="grid gap-1">
                    <Label for="f-gender">{{
                        $t('tally.filters.gender')
                    }}</Label
                    ><NativeSelect
                        id="f-gender"
                        v-model="filter.gender"
                        :options="all(filterOptions.genders)"
                    />
                </div>
                <label
                    v-if="!routes.isGuest"
                    class="flex items-end gap-2 pb-2 text-sm"
                >
                    <input
                        v-model="filter.mine"
                        type="checkbox"
                        class="size-4"
                        data-test="filter-mine"
                    />
                    {{ $t('tally.filters.mine') }}
                </label>
                <div class="grid gap-1">
                    <Label for="f-stance">{{
                        $t('tally.filters.stance')
                    }}</Label
                    ><NativeSelect
                        id="f-stance"
                        v-model="filter.stance"
                        :options="all(filterOptions.stances)"
                    />
                </div>
            </div>
            <div class="mt-3 flex flex-wrap gap-2">
                <Button
                    v-if="canAssess"
                    size="sm"
                    variant="outline"
                    :disabled="filtered.length === 0"
                    data-test="select-filtered"
                    @click="select(filtered.map((m) => m.id))"
                >
                    {{
                        $t('tally.filters.selectAll', {
                            count: filtered.length,
                        })
                    }}
                </Button>
                <Button
                    v-if="canAssess"
                    size="sm"
                    variant="outline"
                    @click="lineOpen = true"
                    >{{ $t('tally.line.open') }}</Button
                >
                <Button
                    v-if="filterActive"
                    size="sm"
                    variant="ghost"
                    @click="resetFilter"
                    >{{ $t('common.reset') }}</Button
                >
            </div>
        </details>

        <!-- Selection bar -->
        <div
            v-if="selected.size > 0 && view !== 'result'"
            class="sticky top-2 z-10 flex flex-wrap items-center gap-2 rounded-lg border bg-background p-2 shadow-md"
            data-test="selection-bar"
        >
            <span class="text-sm font-medium">{{
                $t(
                    'tally.selection.count',
                    { count: selected.size },
                    selected.size,
                )
            }}</span>
            <template v-if="canAssess">
                <Button
                    v-for="stance in STANCE_KEYS"
                    :key="stance"
                    size="sm"
                    variant="outline"
                    :data-test="`set-${stance}`"
                    @click="setSelection(stance)"
                >
                    {{ options.stances[stance] }}
                </Button>
            </template>
            <Button size="sm" variant="ghost" @click="clearSelection">{{
                $t('tally.selection.clear')
            }}</Button>
        </div>

        <!-- Views -->
        <ResultView
            v-if="view === 'result' && result"
            :rows="result.rows"
            :our-position="vote.ourPosition"
        />
        <ListView
            v-else-if="view === 'list'"
            :members="filtered"
            :stance-of="scenario.stanceOf"
            :assessment-of="assessmentOf"
            :selected="selected"
            :our-position="vote.ourPosition"
            :options="options"
            :can-assess="canAssess"
            @cycle="cycle"
            @set="setStance"
            @toggle="toggle"
            @open="(id) => (openId = id)"
        />
        <GroupedView
            v-else-if="view === 'groups'"
            :groups="groupColumns"
            :stance-of="scenario.stanceOf"
            :assessment-of="assessmentOf"
            :selected="selected"
            :our-position="vote.ourPosition"
            :can-assess="canAssess"
            @cycle="cycle"
            @set="setStance"
            @toggle="toggle"
            @open="(id) => (openId = id)"
            @select="select"
        />
        <GroupedView
            v-else-if="view === 'stance'"
            :groups="stanceColumns"
            :stance-of="scenario.stanceOf"
            :assessment-of="assessmentOf"
            :selected="selected"
            :our-position="vote.ourPosition"
            :can-assess="canAssess"
            droppable
            columns="sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7"
            @cycle="cycle"
            @set="setStance"
            @toggle="toggle"
            @open="(id) => (openId = id)"
            @select="select"
        />
        <GroupedView
            v-else-if="view === 'cantons'"
            :groups="cantonColumns"
            :stance-of="scenario.stanceOf"
            :assessment-of="assessmentOf"
            :selected="selected"
            :our-position="vote.ourPosition"
            :can-assess="canAssess"
            columns="grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 xl:grid-cols-6"
            @cycle="cycle"
            @set="setStance"
            @toggle="toggle"
            @open="(id) => (openId = id)"
            @select="select"
        />
        <HemicycleView
            v-else
            :seat-map="seatMap"
            :members="members"
            :visible="visible"
            :stance-of="scenario.stanceOf"
            :assessment-of="assessmentOf"
            :selected="selected"
            :our-position="vote.ourPosition"
            :can-assess="canAssess"
            @cycle="cycle"
            @set="setStance"
            @toggle="toggle"
            @open="(id) => (openId = id)"
            @select="select"
        />

        <p v-if="canAssess" class="text-xs text-muted-foreground">
            {{ $t('tally.help') }}
        </p>
    </div>

    <!-- Tasks of this Entscheid (D-108). -->
    <Sheet v-model:open="tasksOpen">
        <SheetContent
            side="right"
            class="w-full gap-0 overflow-y-auto sm:max-w-lg"
            data-test="tasks-panel"
        >
            <SheetHeader class="border-b">
                <SheetTitle>{{ $t('tasks.tab') }}</SheetTitle>
            </SheetHeader>
            <div class="p-4">
                <TaskList
                    :workspace="slug"
                    :tasks="tasks"
                    :assignees="mentionable"
                    :can-create="can.createTasks ?? false"
                    :context="taskContext"
                    :hide="['affair']"
                    :reload-only="['tasks']"
                />
            </div>
        </SheetContent>
    </Sheet>

    <!-- Discussion: comments on the vote, its scenarios and on members of this
         affair (PLAN.md §4.2), in a non-modal side panel (D-062). -->
    <Sheet v-model:open="discussionOpen" :modal="false">
        <SheetContent
            side="right"
            class="w-full gap-0 overflow-y-auto sm:max-w-lg"
            data-test="discussion-panel"
            @interact-outside="(event: Event) => event.preventDefault()"
        >
            <SheetHeader class="border-b">
                <SheetTitle>{{ $t('comments.discussion') }}</SheetTitle>
                <SheetDescription>{{
                    $t('comments.voteHelp')
                }}</SheetDescription>
            </SheetHeader>
            <div class="p-4">
                <CommentSection
                    ref="commentSection"
                    compact
                    :title="$t('comments.heading')"
                    :count="comments.length"
                    :comments="filteredComments"
                    :workspace="slug"
                    :affair-id="affair.id"
                    :subject="
                        commentSubject === 'vote'
                            ? { type: 'vote', id: vote.id }
                            : { type: 'scenario', id: props.scenario.id }
                    "
                    :mentionable="mentionable"
                    :can-comment="can.comment"
                    :placeholder="
                        commentSubject === 'vote'
                            ? $t('comments.placeholderVote')
                            : $t('comments.placeholderScenario', {
                                  name: props.scenario.name,
                              })
                    "
                    :stances="options.stances"
                    :empty-text="
                        comments.length
                            ? $t('comments.noneForFilter')
                            : $t('comments.empty')
                    "
                    show-subject
                    :reload-only="['comments', 'assessments']"
                >
                    <template #composer-extra>
                        <!-- What the new comment is about: the vote or the scenario shown. -->
                        <div
                            class="flex flex-wrap gap-1 rounded-lg bg-muted p-1 text-sm"
                            role="radiogroup"
                            :aria-label="$t('comments.subjectLabel')"
                        >
                            <button
                                v-for="option in ['vote', 'scenario'] as const"
                                :key="option"
                                type="button"
                                role="radio"
                                :aria-checked="commentSubject === option"
                                class="rounded-md px-3 py-1"
                                :class="
                                    commentSubject === option
                                        ? 'bg-background shadow-xs'
                                        : 'text-muted-foreground hover:text-foreground'
                                "
                                :data-test="`comment-subject-${option}`"
                                @click="commentSubject = option"
                            >
                                {{
                                    option === 'vote'
                                        ? $t('comments.aboutVote')
                                        : $t('comments.aboutScenario', {
                                              name: props.scenario.name,
                                          })
                                }}
                            </button>
                        </div>
                    </template>
                    <template v-if="comments.length" #filters>
                        <div
                            class="flex flex-wrap gap-2 text-xs"
                            :aria-label="$t('comments.filterLabel')"
                        >
                            <button
                                v-for="option in [
                                    'all',
                                    'vote',
                                    'scenario',
                                    'person',
                                ] as const"
                                :key="option"
                                type="button"
                                class="rounded-full border px-2.5 py-0.5"
                                :class="
                                    commentFilter === option
                                        ? 'border-foreground bg-foreground text-background'
                                        : 'text-muted-foreground hover:text-foreground'
                                "
                                :aria-pressed="commentFilter === option"
                                @click="commentFilter = option"
                            >
                                {{ $t(`comments.filters.${option}`) }} ({{
                                    countFor(option)
                                }})
                            </button>
                        </div>
                    </template>
                </CommentSection>
            </div>
        </SheetContent>
    </Sheet>

    <MemberDialog
        :context="{
            workspace: slug,
            affairId: affair.id,
            vote: { id: vote.id, label: `${vote.council} – ${vote.title}` },
            comments,
            personNotes,
            mentionable,
            canComment: can.comment,
            owners: openId !== null ? (owners[openId] ?? []) : [],
            workspaceMembers,
            canAssignOwners: can.assignOwners,
            ownersUrl: routes.isGuest
                ? null
                : ownersRoute({ workspace: slug, affair: affair.id }).url,
            hintsUrl: routes.isGuest
                ? null
                : hintsRoute({ workspace: slug, affair: affair.id }).url,
            interestsUrl: routes.interests({
                workspace: slug,
                affair: affair.id,
            }),
            personUrl:
                openId !== null && !routes.isGuest
                    ? personRoute({ workspace: slug, person: openId }).url
                    : null,
            tasks:
                openId !== null
                    ? tasks.filter((t) => t.person?.id === openId)
                    : [],
            canCreateTasks: can.createTasks ?? false,
            taskContext,
        }"
        :history-url="
            routes.history({ ...params, scenario: props.scenario.id })
        "
        :member="openMember"
        :assessment="openId !== null ? (assessmentOf(openId) ?? null) : null"
        :options="options"
        :our-position="vote.ourPosition"
        :can-assess="canAssess"
        @save="saveMember"
        @close="openId = null"
    />

    <Dialog v-model:open="lineOpen">
        <DialogContent>
            <DialogHeader
                ><DialogTitle>{{
                    $t('tally.line.title')
                }}</DialogTitle></DialogHeader
            >
            <form class="space-y-4" @submit.prevent="applyLine">
                <div class="grid gap-1">
                    <Label for="l-group">{{
                        $t('tally.filters.parlGroup')
                    }}</Label
                    ><SearchableSelect
                        id="l-group"
                        v-model="line.parlGroup"
                        :options="[
                            { value: '', label: '–' },
                            ...filterOptions.parlGroups,
                        ]"
                    />
                </div>
                <div class="grid gap-1">
                    <Label for="l-stance">{{
                        $t('tally.filters.stance')
                    }}</Label
                    ><NativeSelect
                        id="l-stance"
                        v-model="line.stance"
                        :options="options.stances"
                    />
                </div>
                <label class="flex items-center gap-2 text-sm"
                    ><input
                        v-model="line.onlyUnknown"
                        type="checkbox"
                        class="size-4"
                    />
                    {{ $t('tally.line.onlyUnknown') }}</label
                >
                <DialogFooter
                    ><Button
                        type="submit"
                        :disabled="!line.parlGroup"
                        data-test="apply-line"
                        >{{ $t('tally.line.apply') }}</Button
                    ></DialogFooter
                >
            </form>
        </DialogContent>
    </Dialog>
</template>

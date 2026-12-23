<script setup lang="ts">
import followRoutes from '@/routes/workspaces/affairs/follow';
import TaskList from '@/components/tasks/TaskList.vue';
import type { TaskItem } from '@/types';
import {
    Head,
    Link,
    router,
    setLayoutProps,
    useForm,
    usePage,
} from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    ExternalLink,
    FilePen,
    FileText,
    Link2,
    Pin,
    MoreHorizontal,
    Pencil,
    Bell,
    BellRing,
    Plus,
    RefreshCw,
    Trash2,
} from '@lucide/vue';
import { computed, nextTick, onMounted, ref } from 'vue';
import InviteLinksSection from '@/components/guests/InviteLinksSection.vue';
import CommentSection from '@/components/comments/CommentSection.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import InputError from '@/components/InputError.vue';
import LabelBadge from '@/components/LabelBadge.vue';
import LabelPicker from '@/components/LabelPicker.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import VoteBadges from '@/components/tally/VoteBadges.vue';
import { voteFilterCounts, voteMatches } from '@/lib/votes';
import type { VoteFilter } from '@/lib/votes';
import type { SearchableOption } from '@/lib/search';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useAffairRoutes } from '@/composables/useAffairRoutes';
import { formatDate } from '@/composables/useFormat';
import { useTabQuery } from '@/composables/useTabQuery';
import { t } from '@/i18n';
import {
    destroy,
    edit,
    importMethod,
    index,
    resync,
    show,
} from '@/routes/workspaces/affairs';
import { create as createResult } from '@/routes/workspaces/affairs/results';
import {
    destroy as destroyDocument,
    store as storeDocument,
} from '@/routes/workspaces/affairs/documents';
import {
    create as createVote,
    destroy as destroyVote,
    edit as editVote,
    move as moveVote,
} from '@/routes/workspaces/affairs/votes';
import type {
    AffairDetail,
    CommentItem,
    DocumentItem,
    InviteLinkItem,
    LabelChip,
    Mentionable,
    OfficialChangeItem,
    VoteItem,
} from '@/types';

const props = defineProps<{
    affair: AffairDetail;
    relations: {
        shortNumber: string;
        title: string | null;
        type: string | null;
        affairId: string | null;
    }[];
    options: {
        documentKinds: Record<string, string>;
        voteKinds: Record<string, string>;
        councils: Record<string, string>;
        positions: Record<string, string>;
        majorityRules: Record<string, string>;
        labels: LabelChip[];
        stances: Record<string, string>;
        channels: Record<string, string>;
    };
    /** Tasks of the Geschäft, outside every Kommission (D-108). */
    tasks: TaskItem[];
    canCreateTasks: boolean;
    /** Follows it for the digest (D-107); null for guests. */
    following: boolean | null;
    can: {
        update: boolean;
        delete: boolean;
        createVotes: boolean;
        addResults: boolean;
        manageDocuments: boolean;
        manageGuests: boolean;
        comment: boolean;
        createLabels: boolean;
    };
    inviteLinks: InviteLinkItem[];
    comments: CommentItem[];
    mentionable: Mentionable[];
    officialChanges: OfficialChangeItem[];
    /** «Betrifft Ratsmitglied» (D-098). */
    people: SearchableOption[];
    resultingVotes: { id: string; label: string }[];
}>();

const page = usePage();
const routes = useAffairRoutes();
const slug = computed(() => page.props.currentWorkspace?.slug ?? '');
const params = computed(() => ({
    workspace: slug.value,
    affair: props.affair.id,
}));

// Guests have no list of affairs: their trail starts at their affair.
setLayoutProps({
    breadcrumbs: [
        ...(routes.isGuest
            ? []
            : [{ title: t('nav.affairs'), href: index(slug.value) }]),
        {
            title: props.affair.shortNumber ?? props.affair.title,
            href: routes.affair(params.value),
        },
    ],
});

// --- Official texts (D-061) ------------------------------------------------
const texts = computed(() => {
    const official = props.affair.official?.texts;
    if (!official) return [];

    return [
        { key: 'submitted', html: official.submitted, meta: null },
        { key: 'reason', html: official.reason, meta: null },
        { key: 'councilResponse', html: official.councilResponse, meta: null },
        {
            key: 'councilProposal',
            html: official.councilProposal,
            meta: official.councilProposalDate
                ? formatDate(official.councilProposalDate)
                : null,
        },
        {
            key: 'initialSituation',
            html: official.initialSituation,
            meta: null,
        },
    ].filter((text) => text.html);
});

// --- Tabs: state in ?tab=, a #comment-… hash opens the discussion ----------
const tab = useTabQuery(
    [
        'uebersicht',
        'texte',
        'diskussion',
        'aufgaben',
        'dokumente',
        'details',
        'gaeste',
    ] as const,
    () => (window.location.hash.startsWith('#comment-') ? 'diskussion' : null),
);
onMounted(async () => {
    if (tab.value === 'texte' && texts.value.length === 0)
        tab.value = 'uebersicht';
    if (tab.value === 'gaeste' && !props.can.manageGuests)
        tab.value = 'uebersicht';
    if (!window.location.hash.startsWith('#comment-')) return;
    await nextTick();
    document
        .getElementById(window.location.hash.slice(1))
        ?.scrollIntoView({ block: 'center' });
});

// --- Delete affair / vote / document, each with a confirmation -------------
const confirmAffair = ref(false);
const voteToDelete = ref<VoteItem | null>(null);

// Status filter of the Entscheide (D-101).
const voteFilter = ref<VoteFilter>('all');
const filteredVotes = computed(() =>
    props.affair.votes.filter(voteMatches[voteFilter.value]),
);
const voteFilterOptions = computed(() =>
    voteFilterCounts(props.affair.votes).map((o) => ({
        ...o,
        label: t(`affairs.votes.filter.${o.value}`),
    })),
);
// Only worth it once there is more than one kind of status.
const showVoteFilter = computed(() => voteFilterOptions.value.length > 2);
const documentToDelete = ref<DocumentItem | null>(null);

const deleteAffair = () => router.delete(destroy(params.value).url);
const deleteVote = () => {
    if (!voteToDelete.value) return;
    router.delete(
        destroyVote({ ...params.value, vote: voteToDelete.value.id }).url,
        {
            preserveScroll: true,
            onFinish: () => (voteToDelete.value = null),
        },
    );
};
const deleteDocument = () => {
    if (!documentToDelete.value) return;
    router.delete(
        destroyDocument({
            ...params.value,
            document: documentToDelete.value.id,
        }).url,
        {
            preserveScroll: true,
            onFinish: () => (documentToDelete.value = null),
        },
    );
};

const move = (vote: VoteItem, direction: 'up' | 'down') =>
    router.post(
        moveVote({ ...params.value, vote: vote.id }).url,
        { direction },
        { preserveScroll: true },
    );

const resyncing = ref(false);
const runResync = () =>
    router.post(
        resync(params.value).url,
        {},
        {
            preserveScroll: true,
            onStart: () => (resyncing.value = true),
            onFinish: () => (resyncing.value = false),
        },
    );

const importRelated = (shortNumber: string) =>
    router.post(importMethod(slug.value).url, { short_number: shortNumber });

// --- Add a document (dialog): a text, a link or a PDF upload ---------------
const documentDialog = ref(false);
const documentMode = ref<'text' | 'link' | 'file'>('text');
// «Text» is the mode, not a kind to pick.
const fileKinds = computed(() =>
    Object.fromEntries(
        Object.entries(props.options.documentKinds).filter(
            ([kind]) => kind !== 'text',
        ),
    ),
);
const documentForm = useForm<{
    kind: string;
    title: string;
    url: string;
    file: File | null;
}>({
    kind: 'fahne',
    title: '',
    url: '',
    file: null,
});
const addDocument = () => {
    documentForm
        .transform((data) =>
            documentMode.value === 'text'
                ? { kind: 'text', title: data.title }
                : documentMode.value === 'link'
                  ? { kind: data.kind, title: data.title, url: data.url }
                  : { kind: data.kind, title: data.title, file: data.file },
        )
        .post(storeDocument(params.value).url, {
            preserveScroll: true,
            forceFormData: documentMode.value === 'file',
            onSuccess: () => {
                documentForm.reset('title', 'url', 'file');
                documentDialog.value = false;
            },
        });
};
// Kept out of the template: a literal "https://" there trips vue-tsc.
const urlPlaceholder = 'https://';
const onFile = (event: Event) => {
    documentForm.file = (event.target as HTMLInputElement).files?.[0] ?? null;
};

// --- Diskussion: filter by the member a comment is about (D-098) -------------
const personFilter = ref('');
const commentPeople = computed<SearchableOption[]>(() => {
    const counts = new Map<string, { label: string; count: number }>();
    for (const c of props.comments) {
        if (c.subject.type !== 'person') continue;
        const entry = counts.get(c.subject.id) ?? {
            label: c.subject.label ?? c.subject.id,
            count: 0,
        };
        entry.count++;
        counts.set(c.subject.id, entry);
    }
    return [
        { value: '', label: t('comments.allPeople') },
        ...[...counts.entries()]
            .map(([value, { label, count }]) => ({
                value,
                label: `${label} (${count})`,
            }))
            .sort((a, b) => a.label.localeCompare(b.label, 'de-CH')),
    ];
});
const shownComments = computed(() =>
    personFilter.value === ''
        ? props.comments
        : props.comments.filter(
              (c) =>
                  c.subject.type === 'person' &&
                  c.subject.id === personFilter.value,
          ),
);

const councilName = (code: string | null) =>
    code ? (props.options.councils[code] ?? code) : '–';
const hasDetails = computed(
    () =>
        props.affair.official !== null ||
        props.affair.submissionDate !== null ||
        props.affair.topics.length > 0,
);

// Follow for the digest (D-107).
const toggleFollow = () => {
    const url = followRoutes[props.following ? 'destroy' : 'store']({
        workspace: page.props.currentWorkspace?.slug ?? '',
        affair: props.affair.id,
    }).url;
    if (props.following) router.delete(url, { preserveScroll: true });
    else router.post(url, {}, { preserveScroll: true });
};
</script>

<template>
    <Head
        :title="
            affair.shortNumber
                ? `${affair.shortNumber} ${affair.title}`
                : affair.title
        "
    />

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-6 p-4 md:p-6">
        <!-- Header: always visible -->
        <header class="space-y-3">
            <div class="flex items-start justify-between gap-4">
                <div class="min-w-0 space-y-2">
                    <div
                        class="flex flex-wrap items-center gap-2 text-sm text-muted-foreground"
                    >
                        <span v-if="affair.shortNumber" class="font-mono">{{
                            affair.shortNumber
                        }}</span>
                        <Badge v-if="affair.typeName" variant="outline">{{
                            affair.typeName
                        }}</Badge>
                        <span v-if="affair.status">
                            {{ affair.status
                            }}<template v-if="affair.statusDate">
                                ({{ formatDate(affair.statusDate) }})</template
                            >
                        </span>
                    </div>
                    <h1
                        class="text-xl font-semibold tracking-tight text-balance"
                    >
                        {{ affair.title }}
                    </h1>
                </div>
                <div class="flex shrink-0 items-center gap-1">
                    <Button
                        v-if="affair.curiaVistaUrl"
                        variant="outline"
                        size="sm"
                        as-child
                    >
                        <a
                            :href="affair.curiaVistaUrl"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <ExternalLink class="size-4" />
                            <span class="hidden sm:inline">{{
                                $t('affairs.show.curiaVista')
                            }}</span>
                        </a>
                    </Button>
                    <Button
                        v-if="following !== null"
                        variant="outline"
                        size="sm"
                        :aria-pressed="following"
                        :title="$t('notifications.followHelp')"
                        data-test="follow"
                        @click="toggleFollow"
                    >
                        <BellRing v-if="following" class="size-4" />
                        <Bell v-else class="size-4" />
                        <span class="hidden sm:inline">{{
                            following
                                ? $t('notifications.unfollow')
                                : $t('notifications.follow')
                        }}</span>
                    </Button>
                    <DropdownMenu v-if="can.update || can.delete">
                        <DropdownMenuTrigger as-child>
                            <Button
                                variant="ghost"
                                size="icon"
                                :aria-label="$t('common.more')"
                                data-test="affair-menu"
                            >
                                <MoreHorizontal class="size-4" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem
                                v-if="can.update"
                                @select="router.visit(edit(params).url)"
                            >
                                <Pencil class="size-4" />{{ $t('common.edit') }}
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                v-if="can.update && affair.imported"
                                :disabled="resyncing"
                                data-test="resync"
                                @select="runResync"
                            >
                                <RefreshCw
                                    class="size-4"
                                    :class="{ 'animate-spin': resyncing }"
                                />
                                {{ $t('affairs.show.resync') }}
                            </DropdownMenuItem>
                            <template v-if="can.delete">
                                <DropdownMenuSeparator />
                                <DropdownMenuItem
                                    class="text-destructive focus:text-destructive"
                                    @select="confirmAffair = true"
                                >
                                    <Trash2 class="size-4" />{{
                                        $t('common.delete')
                                    }}
                                </DropdownMenuItem>
                            </template>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </div>

            <!-- Labels: the workspace's own tags (D-063) -->
            <div class="flex flex-wrap items-center gap-1.5" data-test="labels">
                <LabelBadge
                    v-for="label in affair.labels"
                    :key="label.id"
                    :label="label"
                />
                <LabelPicker
                    v-if="can.update"
                    :workspace="slug"
                    :affair-id="affair.id"
                    :labels="options.labels"
                    :selected="affair.labels"
                    :can-create="can.createLabels"
                    :reload-only="['affair', 'options']"
                />
                <span
                    v-else-if="affair.labels.length === 0"
                    class="text-xs text-muted-foreground"
                    >{{ $t('affairs.show.noLabels') }}</span
                >
            </div>
        </header>

        <Tabs v-model="tab" :unmount-on-hide="false">
            <TabsList :aria-label="$t('affairs.tabs.label')">
                <TabsTrigger value="uebersicht">{{
                    $t('affairs.tabs.overview')
                }}</TabsTrigger>
                <TabsTrigger v-if="texts.length" value="texte">{{
                    $t('affairs.tabs.texts')
                }}</TabsTrigger>
                <TabsTrigger value="diskussion" data-test="tab-discussion">
                    {{ $t('affairs.tabs.discussion') }}
                    <span class="text-xs text-muted-foreground tabular-nums">{{
                        comments.length
                    }}</span>
                </TabsTrigger>
                <TabsTrigger
                    v-if="following !== null"
                    value="aufgaben"
                    data-test="tab-tasks"
                >
                    {{ $t('tasks.tab') }}
                    <span class="text-xs text-muted-foreground tabular-nums">{{
                        tasks.filter((t) => !t.done).length
                    }}</span>
                </TabsTrigger>
                <TabsTrigger value="dokumente">
                    {{ $t('affairs.tabs.documents') }}
                    <span class="text-xs text-muted-foreground tabular-nums">{{
                        affair.documents.length
                    }}</span>
                </TabsTrigger>
                <TabsTrigger v-if="hasDetails" value="details">{{
                    $t('affairs.tabs.details')
                }}</TabsTrigger>
                <TabsTrigger
                    v-if="can.manageGuests"
                    value="gaeste"
                    data-test="tab-guests"
                    >{{ $t('affairs.tabs.guests') }}</TabsTrigger
                >
            </TabsList>

            <!-- Overview: the Briefing (D-098) and the votes -->
            <TabsContent value="uebersicht" class="space-y-6">
                <section
                    v-if="affair.briefing"
                    class="space-y-2 rounded-lg border bg-card p-4"
                    data-test="briefing"
                >
                    <div class="flex items-center justify-between gap-3">
                        <h2
                            class="flex items-center gap-1.5 text-sm font-medium text-muted-foreground"
                        >
                            <Pin class="size-3.5" />{{ affair.briefing.title }}
                        </h2>
                        <Link
                            :href="
                                routes.document({
                                    ...params,
                                    document: affair.briefing.id,
                                })
                            "
                            class="text-sm underline-offset-4 hover:underline"
                            >{{ $t('affairs.documents.text.open') }}</Link
                        >
                    </div>
                    <!-- eslint-disable-next-line vue/no-v-html -- rendered on the server from checked JSON (D-055) -->
                    <div class="prose-document" v-html="affair.briefing.html" />
                </section>

                <section class="space-y-3">
                    <div class="flex items-center justify-between gap-4">
                        <h2 class="font-medium">
                            {{ $t('affairs.votes.heading') }}
                        </h2>
                        <Button
                            v-if="can.createVotes"
                            size="sm"
                            variant="outline"
                            as-child
                        >
                            <Link
                                :href="createVote(params)"
                                data-test="new-vote"
                                ><Plus class="size-4" />{{
                                    $t('affairs.votes.new')
                                }}</Link
                            >
                        </Button>
                    </div>
                    <p
                        v-if="affair.votes.length === 0"
                        class="rounded-lg border border-dashed p-4 text-sm text-muted-foreground"
                    >
                        {{ $t('affairs.votes.empty') }}
                    </p>
                    <div
                        v-if="showVoteFilter"
                        class="flex flex-wrap gap-1"
                        role="group"
                        :aria-label="$t('affairs.votes.filter.label')"
                        data-test="vote-filter"
                    >
                        <Button
                            v-for="option in voteFilterOptions"
                            :key="option.value"
                            size="sm"
                            :variant="
                                voteFilter === option.value
                                    ? 'secondary'
                                    : 'ghost'
                            "
                            :aria-pressed="voteFilter === option.value"
                            :data-test="`vote-filter-${option.value}`"
                            @click="voteFilter = option.value"
                        >
                            {{ option.label }}
                            <span
                                class="text-xs text-muted-foreground tabular-nums"
                                >{{ option.count }}</span
                            >
                        </Button>
                    </div>
                    <p
                        v-if="affair.votes.length && filteredVotes.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        {{ $t('affairs.votes.noneInFilter') }}
                    </p>
                    <ul
                        v-else-if="affair.votes.length"
                        class="divide-y rounded-lg border"
                        data-test="vote-list"
                    >
                        <li
                            v-for="vote in filteredVotes"
                            :key="vote.id"
                            class="relative flex items-center gap-3 p-3 transition-colors hover:bg-muted/50"
                        >
                            <Badge variant="secondary" class="shrink-0">{{
                                vote.council
                            }}</Badge>
                            <div class="min-w-0 flex-1">
                                <Link
                                    :href="
                                        routes.vote({
                                            ...params,
                                            vote: vote.id,
                                        })
                                    "
                                    class="font-medium after:absolute after:inset-0"
                                    :class="{
                                        'text-muted-foreground line-through':
                                            vote.status === 'zurueckgezogen',
                                    }"
                                    data-test="open-vote"
                                    >{{ vote.title }}</Link
                                >
                                <VoteBadges :vote="vote" class="ml-2" />
                                <p class="text-xs text-muted-foreground">
                                    {{
                                        vote.plannedDate
                                            ? formatDate(vote.plannedDate)
                                            : $t('affairs.votes.unplanned')
                                    }}
                                    · {{ vote.kindLabel }}
                                    <template v-if="vote.author">
                                        ·
                                        {{
                                            $t('affairs.votes.antragBy', {
                                                author: vote.author.name,
                                            })
                                        }}</template
                                    >
                                    <template v-if="vote.billNumber">
                                        ·
                                        <span class="font-mono">{{
                                            vote.billNumber
                                        }}</span></template
                                    >
                                </p>
                                <p
                                    v-if="vote.result"
                                    class="text-xs font-medium"
                                    :class="
                                        vote.result.forUs === null
                                            ? ''
                                            : vote.result.forUs
                                              ? 'text-emerald-700 dark:text-emerald-400'
                                              : 'text-rose-700 dark:text-rose-400'
                                    "
                                    data-test="vote-result"
                                >
                                    {{
                                        $t('results.inList', {
                                            yes: vote.result.yes,
                                            no: vote.result.no,
                                            outcome: $t(
                                                `results.outcomes.${vote.result.outcome}`,
                                            ),
                                        })
                                    }}
                                </p>
                            </div>
                            <span
                                class="shrink-0 rounded-full px-2 py-0.5 text-xs font-medium"
                                :class="
                                    vote.ourPosition === 'yes'
                                        ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300'
                                        : 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300'
                                "
                                :title="
                                    $t('affairs.votes.ourPosition', {
                                        position:
                                            options.positions[vote.ourPosition],
                                    })
                                "
                            >
                                {{ options.positions[vote.ourPosition] }}
                            </span>
                            <DropdownMenu v-if="can.update">
                                <DropdownMenuTrigger as-child>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="relative z-10 shrink-0"
                                        :aria-label="$t('common.more')"
                                        data-test="vote-menu"
                                    >
                                        <MoreHorizontal class="size-4" />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem
                                        @select="
                                            router.visit(
                                                editVote({
                                                    ...params,
                                                    vote: vote.id,
                                                }).url,
                                            )
                                        "
                                    >
                                        <Pencil class="size-4" />{{
                                            $t('common.edit')
                                        }}
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        :disabled="
                                            voteFilter !== 'all' ||
                                            affair.votes[0]?.id === vote.id
                                        "
                                        @select="move(vote, 'up')"
                                    >
                                        <ArrowUp class="size-4" />{{
                                            $t('common.moveUp')
                                        }}
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        :disabled="
                                            voteFilter !== 'all' ||
                                            affair.votes[
                                                affair.votes.length - 1
                                            ]?.id === vote.id
                                        "
                                        @select="move(vote, 'down')"
                                    >
                                        <ArrowDown class="size-4" />{{
                                            $t('common.moveDown')
                                        }}
                                    </DropdownMenuItem>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem
                                        class="text-destructive focus:text-destructive"
                                        @select="voteToDelete = vote"
                                    >
                                        <Trash2 class="size-4" />{{
                                            $t('common.delete')
                                        }}
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </li>
                    </ul>
                </section>

                <!-- Official results, with or without a vote (D-082) -->
                <section
                    v-if="affair.results.length || can.addResults"
                    class="space-y-3"
                >
                    <div class="flex items-center justify-between gap-4">
                        <h2 class="font-medium">
                            {{ $t('results.section.heading') }}
                        </h2>
                        <Button
                            v-if="can.addResults"
                            size="sm"
                            variant="outline"
                            as-child
                        >
                            <Link
                                :href="createResult(params)"
                                data-test="new-result"
                                ><Plus class="size-4" />{{
                                    $t('results.section.new')
                                }}</Link
                            >
                        </Button>
                    </div>
                    <p
                        v-if="affair.results.length === 0"
                        class="rounded-lg border border-dashed p-4 text-sm text-muted-foreground"
                    >
                        {{ $t('results.section.empty') }}
                    </p>
                    <ul
                        v-else
                        class="divide-y rounded-lg border"
                        data-test="result-list"
                    >
                        <li
                            v-for="result in affair.results"
                            :key="result.id"
                            class="relative flex items-center gap-3 p-3 transition-colors hover:bg-muted/50"
                        >
                            <Badge variant="secondary" class="shrink-0">{{
                                result.council
                            }}</Badge>
                            <div class="min-w-0 flex-1">
                                <Link
                                    :href="
                                        routes.result({
                                            ...params,
                                            result: result.id,
                                        })
                                    "
                                    class="font-medium after:absolute after:inset-0"
                                    data-test="open-result"
                                    >{{ result.title }}</Link
                                >
                                <p class="text-xs text-muted-foreground">
                                    {{
                                        [
                                            result.votedAt
                                                ? formatDate(result.votedAt)
                                                : '',
                                            result.reference,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')
                                    }}
                                </p>
                            </div>
                            <p class="shrink-0 text-right text-sm tabular-nums">
                                {{ result.yes }} : {{ result.no }}
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{
                                        $t(`results.outcomes.${result.outcome}`)
                                    }}</span
                                >
                            </p>
                        </li>
                    </ul>
                </section>
            </TabsContent>

            <!-- Texts from Curia Vista (D-061) -->
            <TabsContent
                v-if="texts.length"
                value="texte"
                class="space-y-8"
                data-test="official-texts"
            >
                <section
                    v-for="text in texts"
                    :key="text.key"
                    class="max-w-prose space-y-2"
                >
                    <h2 class="font-medium">
                        {{ $t(`affairs.texts.${text.key}`) }}
                        <span
                            v-if="text.meta"
                            class="text-sm font-normal text-muted-foreground"
                            >({{ text.meta }})</span
                        >
                    </h2>
                    <!-- eslint-disable-next-line vue/no-v-html -- sanitised on import (ParliamentHtml) -->
                    <div class="prose-official" v-html="text.html" />
                </section>
                <p class="text-xs text-muted-foreground">
                    {{ $t('affairs.texts.source') }}
                </p>
            </TabsContent>

            <!-- Discussion: all comments of the affair (roll-up rule, PLAN.md §4.2) -->
            <TabsContent value="diskussion">
                <CommentSection
                    :description="$t('comments.affairHelp')"
                    :count="comments.length"
                    :comments="shownComments"
                    :workspace="slug"
                    :affair-id="affair.id"
                    :subject="{ type: 'affair', id: affair.id }"
                    :mentionable="mentionable"
                    :can-comment="can.comment"
                    :people="people"
                    :resulting-votes="resultingVotes"
                    :stances="options.stances"
                    :channels="options.channels"
                    :empty-text="
                        comments.length
                            ? $t('comments.noneForFilter')
                            : undefined
                    "
                    show-subject
                    :reload-only="['comments']"
                >
                    <template v-if="commentPeople.length > 1" #filters>
                        <div class="flex items-center gap-2 text-sm">
                            <Label for="comment-person-filter">{{
                                $t('comments.filterPerson')
                            }}</Label>
                            <SearchableSelect
                                id="comment-person-filter"
                                v-model="personFilter"
                                :options="commentPeople"
                                class="w-64"
                                data-test="comment-person-filter"
                            />
                        </div>
                    </template>
                </CommentSection>
            </TabsContent>

            <!-- Documents -->
            <TabsContent value="aufgaben">
                <TaskList
                    :workspace="page.props.currentWorkspace?.slug ?? ''"
                    :tasks="tasks"
                    :assignees="mentionable"
                    :can-create="canCreateTasks"
                    :context="{
                        affair: {
                            id: affair.id,
                            label: `${affair.shortNumber ?? ''} ${affair.title}`.trim(),
                        },
                    }"
                    :hide="['affair']"
                    :reload-only="['tasks']"
                />
            </TabsContent>

            <TabsContent value="dokumente" class="space-y-3">
                <div class="flex items-center justify-between gap-4">
                    <h2 class="font-medium">
                        {{ $t('affairs.documents.heading') }}
                    </h2>
                    <Button
                        v-if="can.manageDocuments"
                        size="sm"
                        variant="outline"
                        data-test="open-add-document"
                        @click="documentDialog = true"
                    >
                        <Plus class="size-4" />{{ $t('affairs.documents.add') }}
                    </Button>
                </div>
                <p
                    v-if="affair.documents.length === 0"
                    class="rounded-lg border border-dashed p-4 text-sm text-muted-foreground"
                >
                    {{ $t('affairs.documents.empty') }}
                </p>
                <ul v-else class="divide-y rounded-lg border">
                    <li
                        v-for="document in affair.documents"
                        :key="document.id"
                        class="flex items-center gap-3 p-3 text-sm"
                    >
                        <FilePen
                            v-if="document.isText"
                            class="size-4 shrink-0 text-muted-foreground"
                        />
                        <FileText
                            v-else-if="document.file"
                            class="size-4 shrink-0 text-muted-foreground"
                        />
                        <Link2
                            v-else
                            class="size-4 shrink-0 text-muted-foreground"
                        />
                        <Link
                            v-if="document.isText"
                            :href="
                                routes.document({
                                    ...params,
                                    document: document.id,
                                })
                            "
                            class="min-w-0 flex-1 truncate hover:underline"
                            data-test="text-document"
                        >
                            {{ document.title }}
                        </Link>
                        <a
                            v-else
                            :href="
                                document.file
                                    ? routes.document({
                                          ...params,
                                          document: document.id,
                                      })
                                    : (document.url ?? '#')
                            "
                            target="_blank"
                            rel="noopener noreferrer"
                            class="min-w-0 flex-1 truncate hover:underline"
                        >
                            {{ document.title }}
                        </a>
                        <Badge v-if="document.isBriefing" variant="secondary"
                            ><Pin class="size-3" />{{
                                $t('affairs.documents.text.briefing')
                            }}</Badge
                        >
                        <Badge variant="outline">{{
                            document.kindLabel
                        }}</Badge>
                        <Button
                            v-if="can.manageDocuments"
                            variant="ghost"
                            size="icon"
                            class="text-muted-foreground hover:text-destructive"
                            :aria-label="$t('common.delete')"
                            @click="documentToDelete = document"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </li>
                </ul>
            </TabsContent>

            <!-- Details from Curia Vista -->
            <TabsContent v-if="hasDetails" value="details" class="space-y-6">
                <dl
                    class="grid gap-4 rounded-lg border p-4 text-sm sm:grid-cols-2 lg:grid-cols-4"
                >
                    <div v-if="affair.official?.submittedBy">
                        <dt class="text-muted-foreground">
                            {{ $t('affairs.fields.submittedBy') }}
                        </dt>
                        <dd>{{ affair.official.submittedBy }}</dd>
                    </div>
                    <div v-if="affair.submissionDate">
                        <dt class="text-muted-foreground">
                            {{ $t('affairs.fields.submissionDate') }}
                        </dt>
                        <dd>{{ formatDate(affair.submissionDate) }}</dd>
                    </div>
                    <div v-if="affair.official">
                        <dt class="text-muted-foreground">
                            {{ $t('affairs.fields.firstCouncil') }}
                        </dt>
                        <dd>{{ councilName(affair.official.firstCouncil) }}</dd>
                    </div>
                    <div v-if="affair.official?.department">
                        <dt class="text-muted-foreground">
                            {{ $t('affairs.fields.department') }}
                        </dt>
                        <dd>{{ affair.official.department }}</dd>
                    </div>
                </dl>

                <section class="space-y-2">
                    <h2 class="font-medium">
                        {{ $t('affairs.fields.topics') }}
                    </h2>
                    <div class="flex flex-wrap gap-1.5">
                        <Badge
                            v-for="topic in affair.topics"
                            :key="topic.id"
                            variant="secondary"
                            >{{ topic.name }}</Badge
                        >
                        <span
                            v-if="affair.topics.length === 0"
                            class="text-sm text-muted-foreground"
                            >{{ $t('affairs.show.noTopics') }}</span
                        >
                    </div>
                </section>

                <div v-if="affair.official" class="grid gap-6 lg:grid-cols-2">
                    <section class="space-y-2">
                        <h2 class="font-medium">
                            {{ $t('affairs.show.bills') }}
                        </h2>
                        <ul
                            v-if="affair.official.bills.length"
                            class="space-y-1 text-sm"
                        >
                            <li
                                v-for="bill in affair.official.bills"
                                :key="bill.id"
                            >
                                <span class="font-mono text-muted-foreground">{{
                                    bill.number
                                }}</span>
                                {{ bill.title }}
                            </li>
                        </ul>
                        <p v-else class="text-sm text-muted-foreground">
                            {{ $t('affairs.show.noBills') }}
                        </p>
                    </section>
                    <section
                        v-if="affair.official.rapporteurs.length"
                        class="space-y-2"
                    >
                        <h2 class="font-medium">
                            {{ $t('affairs.show.rapporteurs') }}
                        </h2>
                        <ul class="space-y-1 text-sm">
                            <li
                                v-for="(rapporteur, i) in affair.official
                                    .rapporteurs"
                                :key="i"
                            >
                                {{ rapporteur.name }}
                                <span
                                    v-if="rapporteur.bill"
                                    class="font-mono text-xs text-muted-foreground"
                                    >{{ rapporteur.bill }}</span
                                >
                            </li>
                        </ul>
                    </section>
                </div>

                <section v-if="relations.length" class="space-y-2">
                    <h2 class="font-medium">
                        {{ $t('affairs.show.related') }}
                    </h2>
                    <ul class="divide-y rounded-lg border text-sm">
                        <li
                            v-for="related in relations"
                            :key="related.shortNumber"
                            class="flex items-center gap-3 p-3"
                        >
                            <span class="font-mono text-muted-foreground">{{
                                related.shortNumber
                            }}</span>
                            <span class="min-w-0 flex-1 truncate">{{
                                related.title
                            }}</span>
                            <Badge v-if="related.type" variant="outline">{{
                                related.type
                            }}</Badge>
                            <Button
                                v-if="related.affairId"
                                variant="ghost"
                                size="sm"
                                as-child
                            >
                                <Link
                                    :href="
                                        show({
                                            workspace: slug,
                                            affair: related.affairId,
                                        })
                                    "
                                    >{{ $t('affairs.show.relatedOpen') }}</Link
                                >
                            </Button>
                            <Button
                                v-else-if="can.update"
                                variant="ghost"
                                size="sm"
                                @click="importRelated(related.shortNumber)"
                            >
                                {{ $t('affairs.show.relatedImport') }}
                            </Button>
                        </li>
                    </ul>
                </section>

                <section
                    v-if="affair.official"
                    class="space-y-2"
                    data-test="official-changes"
                >
                    <h2 class="font-medium">
                        {{ $t('affairs.show.officialChanges') }}
                    </h2>
                    <ol
                        v-if="officialChanges.length"
                        class="divide-y rounded-lg border text-sm"
                    >
                        <li
                            v-for="change in officialChanges"
                            :key="change.id"
                            class="flex flex-col gap-1 px-3 py-2 sm:flex-row sm:gap-3"
                            :data-test="`official-change-${change.kind}`"
                        >
                            <span
                                class="shrink-0 text-muted-foreground tabular-nums sm:w-24"
                                >{{ formatDate(change.date) }}</span
                            >
                            <Badge
                                variant="outline"
                                class="w-fit shrink-0 self-start"
                                >{{ change.kindLabel }}</Badge
                            >
                            <span class="min-w-0 break-words">{{
                                change.summary
                            }}</span>
                        </li>
                    </ol>
                    <p v-else class="text-sm text-muted-foreground">
                        {{ $t('affairs.show.noOfficialChanges') }}
                    </p>
                </section>

                <!-- No «last updated»: it would show that another workspace tracks the affair (D-094). -->
                <p
                    v-if="affair.official"
                    class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground"
                    data-test="sync-note"
                >
                    {{ $t('affairs.show.syncNote') }}
                    <Button
                        v-if="can.update"
                        variant="link"
                        size="sm"
                        class="h-auto p-0 text-xs"
                        :disabled="resyncing"
                        data-test="resync-details"
                        @click="runResync"
                        >{{ $t('affairs.show.resync') }}</Button
                    >
                </p>
            </TabsContent>

            <!-- Invite links and guests (PLAN.md §7.4) -->
            <TabsContent v-if="can.manageGuests" value="gaeste">
                <InviteLinksSection :params="params" :links="inviteLinks" />
            </TabsContent>
        </Tabs>
    </div>

    <!-- Add a document -->
    <Dialog v-model:open="documentDialog">
        <DialogContent>
            <form class="space-y-4" @submit.prevent="addDocument">
                <DialogHeader>
                    <DialogTitle>{{ $t('affairs.documents.add') }}</DialogTitle>
                    <DialogDescription>{{
                        $t('affairs.documents.fileHelp')
                    }}</DialogDescription>
                </DialogHeader>
                <div class="flex gap-4 text-sm">
                    <label
                        v-for="mode in ['text', 'link', 'file'] as const"
                        :key="mode"
                        class="flex items-center gap-2"
                    >
                        <input
                            v-model="documentMode"
                            type="radio"
                            :value="mode"
                            :data-test="`document-mode-${mode}`"
                        />
                        {{
                            $t(
                                `affairs.documents.mode${mode[0].toUpperCase()}${mode.slice(1)}`,
                            )
                        }}
                    </label>
                </div>
                <p
                    v-if="documentMode === 'text'"
                    class="text-sm text-muted-foreground"
                >
                    {{ $t('affairs.documents.text.help') }}
                </p>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div v-if="documentMode !== 'text'" class="grid gap-1">
                        <Label for="doc-kind">{{
                            $t('affairs.documents.kind')
                        }}</Label>
                        <NativeSelect
                            id="doc-kind"
                            v-model="documentForm.kind"
                            :options="fileKinds"
                        />
                    </div>
                    <div class="grid gap-1">
                        <Label for="doc-title">{{
                            $t('affairs.documents.title')
                        }}</Label>
                        <Input
                            id="doc-title"
                            v-model="documentForm.title"
                            required
                            maxlength="255"
                        />
                        <InputError :message="documentForm.errors.title" />
                    </div>
                </div>
                <div v-if="documentMode === 'link'" class="grid gap-1">
                    <Label for="doc-url">{{
                        $t('affairs.documents.url')
                    }}</Label>
                    <Input
                        id="doc-url"
                        v-model="documentForm.url"
                        type="url"
                        :placeholder="urlPlaceholder"
                    />
                    <InputError :message="documentForm.errors.url" />
                </div>
                <div v-else-if="documentMode === 'file'" class="grid gap-1">
                    <Label for="doc-file">{{
                        $t('affairs.documents.file')
                    }}</Label>
                    <input
                        id="doc-file"
                        type="file"
                        accept="application/pdf"
                        class="text-sm"
                        @change="onFile"
                    />
                    <InputError :message="documentForm.errors.file" />
                </div>
                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="secondary"
                        @click="documentDialog = false"
                        >{{ $t('common.cancel') }}</Button
                    >
                    <Button
                        type="submit"
                        :disabled="documentForm.processing"
                        data-test="add-document"
                    >
                        {{ $t('affairs.documents.add') }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <ConfirmDialog
        v-model:open="confirmAffair"
        :title="$t('affairs.show.deleteTitle')"
        :description="$t('affairs.show.deleteDescription')"
        :confirm-label="$t('common.delete')"
        @confirm="deleteAffair"
    />
    <ConfirmDialog
        :open="voteToDelete !== null"
        :title="$t('affairs.votes.deleteTitle')"
        :description="voteToDelete?.title"
        :confirm-label="$t('common.delete')"
        @update:open="(open) => !open && (voteToDelete = null)"
        @confirm="deleteVote"
    />
    <ConfirmDialog
        :open="documentToDelete !== null"
        :title="$t('affairs.documents.deleteTitle')"
        :description="documentToDelete?.title"
        :confirm-label="$t('common.delete')"
        @update:open="(open) => !open && (documentToDelete = null)"
        @confirm="deleteDocument"
    />
</template>

<script setup lang="ts">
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
    FileText,
    Link2,
    Pencil,
    Plus,
    RefreshCw,
    Trash2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import CommentComposer from '@/components/comments/CommentComposer.vue';
import CommentThread from '@/components/comments/CommentThread.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import LabelBadge from '@/components/LabelBadge.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDate, formatDateTime } from '@/composables/useFormat';
import { t } from '@/i18n';
import {
    destroy,
    edit,
    importMethod,
    index,
    resync,
    show,
} from '@/routes/workspaces/affairs';
import {
    destroy as destroyDocument,
    show as showDocument,
    store as storeDocument,
} from '@/routes/workspaces/affairs/documents';
import {
    create as createVote,
    destroy as destroyVote,
    edit as editVote,
    move as moveVote,
    show as showVote,
} from '@/routes/workspaces/affairs/votes';
import type {
    AffairDetail,
    CommentItem,
    DocumentItem,
    Mentionable,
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
    };
    can: {
        update: boolean;
        delete: boolean;
        createVotes: boolean;
        manageDocuments: boolean;
        comment: boolean;
    };
    comments: CommentItem[];
    mentionable: Mentionable[];
}>();

const page = usePage();
const slug = computed(() => page.props.currentWorkspace?.slug ?? '');
const params = computed(() => ({
    workspace: slug.value,
    affair: props.affair.id,
}));

setLayoutProps({
    breadcrumbs: [
        { title: t('nav.affairs'), href: index(slug.value) },
        {
            title: props.affair.shortNumber ?? props.affair.title,
            href: show(params.value),
        },
    ],
});

// Delete affair / vote / document, each with a confirmation.
const confirmAffair = ref(false);
const voteToDelete = ref<VoteItem | null>(null);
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

// Add a document: a link or a PDF upload.
const documentMode = ref<'link' | 'file'>('link');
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
            documentMode.value === 'link'
                ? { kind: data.kind, title: data.title, url: data.url }
                : { kind: data.kind, title: data.title, file: data.file },
        )
        .post(storeDocument(params.value).url, {
            preserveScroll: true,
            forceFormData: documentMode.value === 'file',
            onSuccess: () => documentForm.reset('title', 'url', 'file'),
        });
};
const onFile = (event: Event) => {
    documentForm.file = (event.target as HTMLInputElement).files?.[0] ?? null;
};

const councilName = (code: string | null) =>
    code ? (props.options.councils[code] ?? code) : '–';
</script>

<template>
    <Head
        :title="
            affair.shortNumber
                ? `${affair.shortNumber} ${affair.title}`
                : affair.title
        "
    />

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-8 p-4 md:p-6">
        <!-- Header -->
        <header class="space-y-3">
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
            <h1 class="text-xl font-semibold tracking-tight">
                {{ affair.title }}
            </h1>
            <div class="flex flex-wrap gap-2">
                <Button v-if="can.update" variant="outline" size="sm" as-child>
                    <Link :href="edit(params)"
                        ><Pencil class="size-4" />{{ $t('common.edit') }}</Link
                    >
                </Button>
                <Button
                    v-if="can.update && affair.imported"
                    variant="outline"
                    size="sm"
                    :disabled="resyncing"
                    data-test="resync"
                    @click="runResync"
                >
                    <RefreshCw
                        class="size-4"
                        :class="{ 'animate-spin': resyncing }"
                    />
                    {{ $t('affairs.show.resync') }}
                </Button>
                <Button
                    v-if="affair.curiaVistaUrl"
                    variant="ghost"
                    size="sm"
                    as-child
                >
                    <a
                        :href="affair.curiaVistaUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        <ExternalLink class="size-4" />{{
                            $t('affairs.show.curiaVista')
                        }}
                    </a>
                </Button>
                <Button
                    v-if="can.delete"
                    variant="ghost"
                    size="sm"
                    class="text-destructive"
                    @click="confirmAffair = true"
                >
                    <Trash2 class="size-4" />{{ $t('common.delete') }}
                </Button>
            </div>
            <p
                v-if="affair.official?.syncedAt"
                class="text-xs text-muted-foreground"
            >
                {{
                    $t('affairs.show.syncedAt', {
                        date: formatDateTime(affair.official.syncedAt),
                    })
                }}
            </p>
        </header>

        <!-- Facts -->
        <dl
            v-if="affair.official || affair.submissionDate"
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

        <section v-if="affair.summary" class="space-y-2">
            <h2 class="font-medium">{{ $t('affairs.fields.summary') }}</h2>
            <p class="text-sm whitespace-pre-line">{{ affair.summary }}</p>
        </section>

        <!-- Topics and labels -->
        <section class="space-y-2">
            <h2 class="font-medium">
                {{ $t('affairs.show.topicsAndLabels') }}
            </h2>
            <div class="flex flex-wrap items-center gap-2">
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
                <span class="text-muted-foreground">·</span>
                <LabelBadge
                    v-for="label in affair.labels"
                    :key="label.id"
                    :label="label"
                />
                <span
                    v-if="affair.labels.length === 0"
                    class="text-sm text-muted-foreground"
                    >{{ $t('affairs.show.noLabels') }}</span
                >
            </div>
        </section>

        <!-- Votes -->
        <section class="space-y-3">
            <div class="flex items-center justify-between gap-4">
                <Heading variant="small" :title="$t('affairs.votes.heading')" />
                <Button v-if="can.createVotes" size="sm" as-child>
                    <Link :href="createVote(params)" data-test="new-vote"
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
            <ul v-else class="divide-y rounded-lg border" data-test="vote-list">
                <li
                    v-for="(vote, i) in affair.votes"
                    :key="vote.id"
                    class="flex flex-col gap-2 p-4 sm:flex-row sm:items-center"
                >
                    <div class="min-w-0 flex-1 space-y-1">
                        <p class="flex flex-wrap items-center gap-2">
                            <Badge>{{ vote.council }}</Badge>
                            <Link
                                :href="showVote({ ...params, vote: vote.id })"
                                class="font-medium hover:underline"
                                data-test="open-vote"
                                >{{ vote.title }}</Link
                            >
                            <span class="text-xs text-muted-foreground">{{
                                vote.kindLabel
                            }}</span>
                            <span
                                v-if="vote.billNumber"
                                class="font-mono text-xs text-muted-foreground"
                                >{{ vote.billNumber }}</span
                            >
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{
                                vote.plannedDate
                                    ? $t('affairs.votes.planned', {
                                          date: formatDate(vote.plannedDate),
                                      })
                                    : $t('affairs.votes.unplanned')
                            }}
                            ·
                            {{
                                $t('affairs.votes.ourPosition', {
                                    position:
                                        options.positions[vote.ourPosition],
                                })
                            }}
                            · {{ vote.majorityRuleLabel }} ·
                            {{
                                $t('affairs.votes.rosterDate', {
                                    date: formatDate(vote.rosterDate),
                                })
                            }}
                        </p>
                    </div>
                    <div v-if="can.update" class="flex items-center gap-1">
                        <Button
                            variant="ghost"
                            size="icon"
                            :disabled="i === 0"
                            :aria-label="$t('common.moveUp')"
                            @click="move(vote, 'up')"
                        >
                            <ArrowUp class="size-4" />
                        </Button>
                        <Button
                            variant="ghost"
                            size="icon"
                            :disabled="i === affair.votes.length - 1"
                            :aria-label="$t('common.moveDown')"
                            @click="move(vote, 'down')"
                        >
                            <ArrowDown class="size-4" />
                        </Button>
                        <Button
                            variant="ghost"
                            size="icon"
                            as-child
                            :aria-label="$t('common.edit')"
                        >
                            <Link :href="editVote({ ...params, vote: vote.id })"
                                ><Pencil class="size-4"
                            /></Link>
                        </Button>
                        <Button
                            variant="ghost"
                            size="icon"
                            class="text-destructive"
                            :aria-label="$t('common.delete')"
                            @click="voteToDelete = vote"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </div>
                </li>
            </ul>
        </section>

        <!-- Documents -->
        <section class="space-y-3">
            <Heading variant="small" :title="$t('affairs.documents.heading')" />
            <p
                v-if="affair.documents.length === 0"
                class="text-sm text-muted-foreground"
            >
                {{ $t('affairs.documents.empty') }}
            </p>
            <ul v-else class="divide-y rounded-lg border">
                <li
                    v-for="document in affair.documents"
                    :key="document.id"
                    class="flex items-center gap-3 p-3 text-sm"
                >
                    <FileText
                        v-if="document.file"
                        class="size-4 shrink-0 text-muted-foreground"
                    />
                    <Link2
                        v-else
                        class="size-4 shrink-0 text-muted-foreground"
                    />
                    <a
                        v-if="document.file"
                        :href="
                            showDocument({ ...params, document: document.id })
                                .url
                        "
                        target="_blank"
                        class="min-w-0 flex-1 truncate hover:underline"
                    >
                        {{ document.title }}
                    </a>
                    <a
                        v-else-if="document.url"
                        :href="document.url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="min-w-0 flex-1 truncate hover:underline"
                    >
                        {{ document.title }}
                    </a>
                    <Badge variant="outline">{{ document.kindLabel }}</Badge>
                    <Button
                        v-if="can.manageDocuments"
                        variant="ghost"
                        size="icon"
                        class="text-destructive"
                        :aria-label="$t('common.delete')"
                        @click="documentToDelete = document"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </li>
            </ul>

            <form
                v-if="can.manageDocuments"
                class="grid gap-3 rounded-lg border p-4 sm:grid-cols-2"
                @submit.prevent="addDocument"
            >
                <div class="grid gap-1">
                    <Label for="doc-kind">{{
                        $t('affairs.documents.kind')
                    }}</Label>
                    <NativeSelect
                        id="doc-kind"
                        v-model="documentForm.kind"
                        :options="options.documentKinds"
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
                <div class="flex gap-4 text-sm sm:col-span-2">
                    <label class="flex items-center gap-2">
                        <input
                            v-model="documentMode"
                            type="radio"
                            value="link"
                        />
                        {{ $t('affairs.documents.modeLink') }}
                    </label>
                    <label class="flex items-center gap-2">
                        <input
                            v-model="documentMode"
                            type="radio"
                            value="file"
                        />
                        {{ $t('affairs.documents.modeFile') }}
                    </label>
                </div>
                <div
                    v-if="documentMode === 'link'"
                    class="grid gap-1 sm:col-span-2"
                >
                    <Label for="doc-url">{{
                        $t('affairs.documents.url')
                    }}</Label>
                    <Input
                        id="doc-url"
                        v-model="documentForm.url"
                        type="url"
                        placeholder="https://"
                    />
                    <InputError :message="documentForm.errors.url" />
                </div>
                <div v-else class="grid gap-1 sm:col-span-2">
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
                    <p class="text-xs text-muted-foreground">
                        {{ $t('affairs.documents.fileHelp') }}
                    </p>
                    <InputError :message="documentForm.errors.file" />
                </div>
                <div class="sm:col-span-2">
                    <Button
                        type="submit"
                        size="sm"
                        :disabled="documentForm.processing"
                        data-test="add-document"
                    >
                        {{ $t('affairs.documents.add') }}
                    </Button>
                </div>
            </form>
        </section>

        <!-- Discussion: all comments of the affair (roll-up rule, PLAN.md §4.2) -->
        <section id="comments" class="space-y-3">
            <Heading
                variant="small"
                :title="$t('comments.heading')"
                :description="$t('comments.affairHelp')"
            />
            <CommentComposer
                v-if="can.comment"
                :workspace="slug"
                :affair-id="affair.id"
                :subject="{ type: 'affair', id: affair.id }"
                :mentionable="mentionable"
                :reload-only="['comments']"
            />
            <CommentThread
                :comments="comments"
                :workspace="slug"
                :mentionable="mentionable"
                :can-comment="can.comment"
                show-subject
                :reload-only="['comments']"
            />
        </section>

        <!-- Official details -->
        <section v-if="affair.official" class="grid gap-6 lg:grid-cols-2">
            <div class="space-y-2">
                <h2 class="font-medium">{{ $t('affairs.show.bills') }}</h2>
                <ul
                    v-if="affair.official.bills.length"
                    class="space-y-1 text-sm"
                >
                    <li v-for="bill in affair.official.bills" :key="bill.id">
                        <span class="font-mono text-muted-foreground">{{
                            bill.number
                        }}</span>
                        {{ bill.title }}
                    </li>
                </ul>
                <p v-else class="text-sm text-muted-foreground">
                    {{ $t('affairs.show.noBills') }}
                </p>
            </div>
            <div v-if="affair.official.rapporteurs.length" class="space-y-2">
                <h2 class="font-medium">
                    {{ $t('affairs.show.rapporteurs') }}
                </h2>
                <ul class="space-y-1 text-sm">
                    <li
                        v-for="(rapporteur, i) in affair.official.rapporteurs"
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
            </div>
            <div v-if="relations.length" class="space-y-2 lg:col-span-2">
                <h2 class="font-medium">{{ $t('affairs.show.related') }}</h2>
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
            </div>
        </section>
    </div>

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

<script setup lang="ts">
import { Head, router, setLayoutProps, usePage } from '@inertiajs/vue3';
import { Download, History, Pencil, Pin, PinOff } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import DocumentEditor from '@/components/documents/DocumentEditor.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAffairRoutes } from '@/composables/useAffairRoutes';
import { formatDateTime } from '@/composables/useFormat';
import { t } from '@/i18n';
import { index as affairsIndex } from '@/routes/workspaces/affairs';
import {
    briefing,
    restore,
    update,
} from '@/routes/workspaces/affairs/documents';

/**
 * A text document (D-098): read, write, versions. No live co-editing: a save
 * based on an older version is refused, and the page says so.
 */
const props = defineProps<{
    affair: { id: string; title: string; shortNumber: string | null };
    document: {
        id: string;
        title: string;
        html: string;
        json: Record<string, unknown>;
        version: number;
        isBriefing: boolean;
        updatedAt: string | null;
        updatedBy: string | null;
    };
    versions: {
        version: number;
        title: string;
        author: string | null;
        createdAt: string | null;
        restoredFrom: number | null;
    }[];
    /** An older version shown instead of the current one. */
    viewing: { version: number; title: string; html: string } | null;
    can: { update: boolean };
}>();

const page = usePage();
const routes = useAffairRoutes();
const slug = page.props.currentWorkspace?.slug ?? '';
const params = computed(() => ({
    workspace: slug,
    affair: props.affair.id,
    document: props.document.id,
}));
const affairParams = { workspace: slug, affair: props.affair.id };

setLayoutProps({
    breadcrumbs: [
        ...(routes.isGuest
            ? []
            : [{ title: t('nav.affairs'), href: affairsIndex(slug) }]),
        {
            title: props.affair.shortNumber ?? props.affair.title,
            href: routes.affair(affairParams),
        },
        {
            title: props.document.title,
            href: routes.document({
                ...affairParams,
                document: props.document.id,
            }),
        },
    ],
});

// --- Writing -------------------------------------------------------------------
const editing = ref(
    props.can.update &&
        new URLSearchParams(window.location.search).get('edit') === '1',
);
const editor = ref<InstanceType<typeof DocumentEditor> | null>(null);
const title = ref(props.document.title);
const dirty = ref(false);
const saving = ref(false);
const errors = ref<Record<string, string>>({});
// The version this edit started from: a newer one on the server is a conflict.
const basedOn = ref(props.document.version);

const startEditing = () => {
    title.value = props.document.title;
    basedOn.value = props.document.version;
    errors.value = {};
    dirty.value = false;
    editing.value = true;
};
const stopEditing = () => {
    if (dirty.value && !window.confirm(t('documents.discard'))) return;
    editing.value = false;
    dirty.value = false;
    errors.value = {};
};

const save = () => {
    const body = editor.value?.json();
    if (!body || saving.value) return;
    router.put(
        update(params.value).url,
        { title: title.value, body, version: basedOn.value },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => ((saving.value = true), (errors.value = {})),
            onFinish: () => (saving.value = false),
            onError: (e) => (errors.value = e),
            onSuccess: () => {
                dirty.value = false;
                editing.value = false;
                basedOn.value = props.document.version;
            },
        },
    );
};

// Conflict: show the newer text, keep what was written in the editor.
const conflict = computed(() => errors.value.version);
const loadLatest = () =>
    router.reload({
        only: ['document', 'versions'],
        onSuccess: () => {
            if (
                !dirty.value ||
                window.confirm(t('documents.conflictReplace'))
            ) {
                editor.value?.set(props.document.json);
                title.value = props.document.title;
                dirty.value = false;
            }
            basedOn.value = props.document.version;
            errors.value = {};
        },
    });

const warn = (event: BeforeUnloadEvent) => {
    if (editing.value && dirty.value) event.preventDefault();
};
onMounted(() => window.addEventListener('beforeunload', warn));
onBeforeUnmount(() => window.removeEventListener('beforeunload', warn));

// --- Versions and Briefing ----------------------------------------------------------
const historyOpen = ref(props.viewing !== null);
const showVersion = (version: number | null) =>
    router.get(
        routes.document({ ...affairParams, document: props.document.id }),
        version === null ? {} : { version },
        { only: ['viewing'], preserveState: true, preserveScroll: true },
    );
const restoreVersion = (version: number) => {
    if (!window.confirm(t('documents.restoreConfirm', { version }))) return;
    router.post(
        restore({ ...params.value, version }).url,
        {},
        {
            preserveScroll: true,
        },
    );
};
const pin = (pinned: boolean) =>
    router.put(
        briefing(params.value).url,
        { pinned },
        { preserveScroll: true, only: ['document'] },
    );
</script>

<template>
    <Head :title="document.title" />

    <div class="mx-auto flex w-full max-w-6xl gap-6 p-4 md:p-6">
        <div class="min-w-0 flex-1 space-y-4">
            <header class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 space-y-1">
                    <h1
                        v-if="!editing"
                        class="text-xl font-semibold tracking-tight text-balance"
                    >
                        {{ document.title }}
                    </h1>
                    <p
                        class="flex flex-wrap items-center gap-2 text-sm text-muted-foreground"
                    >
                        <Badge v-if="document.isBriefing" variant="secondary"
                            ><Pin class="size-3" />{{
                                $t('affairs.documents.text.briefing')
                            }}</Badge
                        >
                        <span
                            v-if="document.updatedAt"
                            data-test="document-meta"
                            >{{
                                document.updatedBy
                                    ? $t('documents.savedBy', {
                                          version: document.version,
                                          name: document.updatedBy,
                                          date: formatDateTime(
                                              document.updatedAt,
                                          ),
                                      })
                                    : $t('documents.saved', {
                                          version: document.version,
                                          date: formatDateTime(
                                              document.updatedAt,
                                          ),
                                      })
                            }}</span
                        >
                    </p>
                </div>
                <div v-if="!editing" class="flex flex-wrap gap-1">
                    <Button
                        v-if="can.update"
                        size="sm"
                        data-test="edit-document"
                        @click="startEditing"
                        ><Pencil class="size-4" />{{
                            $t('common.edit')
                        }}</Button
                    >
                    <Button
                        v-if="can.update"
                        size="sm"
                        variant="outline"
                        :data-test="document.isBriefing ? 'unpin' : 'pin'"
                        @click="pin(!document.isBriefing)"
                    >
                        <PinOff v-if="document.isBriefing" class="size-4" />
                        <Pin v-else class="size-4" />
                        {{
                            document.isBriefing
                                ? $t('documents.unpin')
                                : $t('documents.pin')
                        }}
                    </Button>
                    <Button size="sm" variant="outline" as-child>
                        <a
                            :href="
                                routes.documentMarkdown({
                                    ...affairParams,
                                    document: document.id,
                                })
                            "
                            data-test="download-markdown"
                            ><Download class="size-4" />{{
                                $t('documents.markdown')
                            }}</a
                        >
                    </Button>
                    <Button size="sm" variant="outline" as-child>
                        <a
                            :href="
                                routes.documentPdf({
                                    ...affairParams,
                                    document: document.id,
                                })
                            "
                            data-test="download-pdf"
                            ><Download class="size-4" />{{
                                $t('documents.pdf')
                            }}</a
                        >
                    </Button>
                    <Button
                        v-if="versions.length"
                        size="sm"
                        variant="ghost"
                        :aria-pressed="historyOpen"
                        data-test="toggle-history"
                        @click="historyOpen = !historyOpen"
                        ><History class="size-4" />{{
                            $t('documents.versions')
                        }}</Button
                    >
                </div>
            </header>

            <!-- Writing -->
            <form v-if="editing" class="space-y-3" @submit.prevent="save">
                <div class="grid gap-1">
                    <Label for="document-title">{{
                        $t('affairs.documents.title')
                    }}</Label>
                    <Input
                        id="document-title"
                        v-model="title"
                        required
                        maxlength="255"
                        @input="dirty = true"
                    />
                    <InputError :message="errors.title" />
                </div>
                <div
                    v-if="conflict"
                    class="space-y-2 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100"
                    role="alert"
                    data-test="conflict"
                >
                    <p class="font-medium">{{ conflict }}</p>
                    <p>{{ $t('documents.conflictHelp') }}</p>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        data-test="load-latest"
                        @click="loadLatest"
                        >{{ $t('documents.loadLatest') }}</Button
                    >
                </div>
                <DocumentEditor
                    ref="editor"
                    :initial="document.json"
                    :placeholder="$t('documents.placeholder')"
                    @change="dirty = true"
                    @save="save"
                />
                <InputError :message="errors.body" />
                <div class="flex items-center justify-between gap-2">
                    <p class="text-xs text-muted-foreground">
                        {{ $t('documents.help') }}
                    </p>
                    <div class="flex gap-2">
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            @click="stopEditing"
                            >{{ $t('common.cancel') }}</Button
                        >
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="saving"
                            data-test="save-document"
                            >{{ $t('common.save') }}</Button
                        >
                    </div>
                </div>
            </form>

            <!-- An older version -->
            <template v-else-if="viewing">
                <div
                    class="flex flex-wrap items-center justify-between gap-2 rounded-lg border bg-muted/50 p-3 text-sm"
                    data-test="viewing-version"
                >
                    <span>{{
                        $t('documents.viewing', { version: viewing.version })
                    }}</span>
                    <div class="flex gap-2">
                        <Button
                            size="sm"
                            variant="ghost"
                            @click="showVersion(null)"
                            >{{ $t('documents.backToCurrent') }}</Button
                        >
                        <Button
                            v-if="can.update"
                            size="sm"
                            data-test="restore-version"
                            @click="restoreVersion(viewing.version)"
                            >{{ $t('documents.restore') }}</Button
                        >
                    </div>
                </div>
                <h2 class="text-lg font-medium">{{ viewing.title }}</h2>
                <!-- eslint-disable-next-line vue/no-v-html -- rendered on the server from checked JSON (D-055) -->
                <div class="prose-document" v-html="viewing.html" />
            </template>

            <!-- The current text -->
            <template v-else>
                <!-- eslint-disable-next-line vue/no-v-html -- rendered on the server from checked JSON (D-055) -->
                <div
                    v-if="document.html.replace(/<[^>]*>/g, '').trim()"
                    class="prose-document"
                    data-test="document-body"
                    v-html="document.html"
                />
                <p
                    v-else
                    class="rounded-lg border border-dashed p-4 text-sm text-muted-foreground"
                >
                    {{ $t('documents.empty') }}
                </p>
            </template>
        </div>

        <!-- Versions -->
        <aside
            v-if="historyOpen && !editing && versions.length"
            class="w-64 shrink-0 space-y-2"
            data-test="versions"
        >
            <h2 class="text-sm font-medium">{{ $t('documents.versions') }}</h2>
            <ol class="divide-y rounded-lg border text-sm">
                <li v-for="v in versions" :key="v.version">
                    <button
                        type="button"
                        class="w-full p-2 text-left hover:bg-muted/50"
                        :class="{
                            'bg-muted':
                                (viewing?.version ?? document.version) ===
                                v.version,
                        }"
                        :data-test="`version-${v.version}`"
                        @click="
                            showVersion(
                                v.version === document.version
                                    ? null
                                    : v.version,
                            )
                        "
                    >
                        <span class="font-medium">{{
                            $t('documents.version', { version: v.version })
                        }}</span>
                        <span
                            v-if="v.version === document.version"
                            class="text-xs text-muted-foreground"
                        >
                            · {{ $t('documents.current') }}</span
                        >
                        <span class="block text-xs text-muted-foreground">
                            {{ v.author ?? '–' }}
                            <template v-if="v.createdAt">
                                · {{ formatDateTime(v.createdAt) }}</template
                            >
                        </span>
                        <span
                            v-if="v.restoredFrom"
                            class="block text-xs text-muted-foreground"
                            >{{
                                $t('documents.restoredFrom', {
                                    version: v.restoredFrom,
                                })
                            }}</span
                        >
                    </button>
                </li>
            </ol>
        </aside>
    </div>
</template>

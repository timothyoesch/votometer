<script setup lang="ts">
import {
    Head,
    Link,
    router,
    setLayoutProps,
    useForm,
    usePage,
} from '@inertiajs/vue3';
import { Pencil, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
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
import { Label } from '@/components/ui/label';
import { useAffairRoutes } from '@/composables/useAffairRoutes';
import { formatDateTime } from '@/composables/useFormat';
import { t } from '@/i18n';
import { index as affairsIndex } from '@/routes/workspaces/affairs';
import { destroy, update } from '@/routes/workspaces/affairs/results';
import type { DecisionRow, OfficialDecision, ResultDetail } from '@/types';

/** An official result, with or without votes compared with it (D-082). */
const props = defineProps<{
    affair: { id: string; title: string; shortNumber: string | null };
    result: ResultDetail;
    votes: { id: string; title: string }[];
    options: { majorityRules: Record<string, string> };
    can: { update: boolean; delete: boolean };
}>();

const page = usePage();
const routes = useAffairRoutes();
const slug = page.props.currentWorkspace?.slug ?? '';
const affairParams = { workspace: slug, affair: props.affair.id };
const params = { ...affairParams, result: props.result.id };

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
            title: `${props.result.council} – ${props.result.title}`,
            href: routes.result(params),
        },
    ],
});

// --- By parl group ---------------------------------------------------------------
type Column = 'yes' | 'no' | 'abstain' | 'others';
const columnOf = (decision: OfficialDecision): Column =>
    decision === 'yes' || decision === 'no' || decision === 'abstain'
        ? decision
        : 'others';

const groups = computed(() => {
    const byName = new Map<
        string,
        { name: string; color: string | null } & Record<Column, number>
    >();
    for (const row of props.result.rows) {
        const name = row.parlGroup?.abbreviation ?? '';
        const group = byName.get(name) ?? {
            name,
            color: row.parlGroup?.color ?? null,
            yes: 0,
            no: 0,
            abstain: 0,
            others: 0,
        };
        group[columnOf(row.decision)]++;
        byName.set(name, group);
    }
    // The largest first, people without a group last.
    const size = (g: Record<Column, number>) =>
        g.yes + g.no + g.abstain + g.others;
    return [...byName.values()].sort(
        (a, b) =>
            Number(a.name === '') - Number(b.name === '') || size(b) - size(a),
    );
});

// --- Members -----------------------------------------------------------------------
const search = ref('');
// The database doesn't know that «ä» belongs to «a».
const rows = computed(() =>
    [...props.result.rows].sort((a, b) =>
        a.name.localeCompare(b.name, 'de-CH'),
    ),
);
const shown = computed(() => {
    const words = search.value.toLowerCase().split(/\s+/).filter(Boolean);
    return rows.value.filter((row) => {
        const text =
            `${row.name} ${row.canton ?? ''} ${row.parlGroup?.abbreviation ?? ''} ${t(`results.decisions.${row.decision}`)}`.toLowerCase();
        return words.every((word) => text.includes(word));
    });
});
const about = (row: DecisionRow) =>
    [row.parlGroup?.abbreviation, row.canton].filter(Boolean).join(' · ');
// Plain Ja and Nein: without a vote, nobody said which one is «ours».
const CHIP: Record<Column, string> = {
    yes: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300',
    no: 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300',
    abstain:
        'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300',
    others: 'bg-muted text-muted-foreground',
};

// --- Edit and delete ------------------------------------------------------------------
const editOpen = ref(false);
const form = useForm({
    title: props.result.title,
    majority_rule: props.result.majorityRule as string,
});
const openEdit = () => {
    form.title = props.result.title;
    form.majority_rule = props.result.majorityRule;
    form.clearErrors();
    editOpen.value = true;
};
const save = () =>
    form.patch(update(params).url, {
        preserveScroll: true,
        onSuccess: () => (editOpen.value = false),
    });

const deleteOpen = ref(false);
const deleteError = ref<string | undefined>();
const remove = () => {
    deleteOpen.value = false;
    router.delete(destroy(params).url, {
        preserveScroll: true,
        onError: (errors) => (deleteError.value = errors.result),
    });
};
</script>

<template>
    <Head :title="result.title" />

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-6 p-4 md:p-6">
        <header class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0 space-y-2">
                <div
                    class="flex flex-wrap items-center gap-2 text-sm text-muted-foreground"
                >
                    <Badge variant="secondary">{{
                        $t(`results.councils.${result.council}`)
                    }}</Badge>
                    <span v-if="result.votedAt">{{
                        formatDateTime(result.votedAt)
                    }}</span>
                    <span v-if="result.reference" class="font-mono">{{
                        result.reference
                    }}</span>
                </div>
                <h1 class="text-xl font-semibold tracking-tight text-balance">
                    {{ result.title }}
                </h1>
            </div>
            <div v-if="can.update || can.delete" class="flex gap-1">
                <Button
                    v-if="can.update"
                    variant="outline"
                    size="sm"
                    data-test="edit-result"
                    @click="openEdit"
                    ><Pencil class="size-4" />{{ $t('common.edit') }}</Button
                >
                <Button
                    v-if="can.delete"
                    variant="ghost"
                    size="sm"
                    :disabled="votes.length > 0"
                    :aria-describedby="
                        votes.length > 0 ? 'delete-blocked' : undefined
                    "
                    data-test="delete-result"
                    @click="deleteOpen = true"
                    ><Trash2 class="size-4" />{{ $t('common.delete') }}</Button
                >
            </div>
        </header>
        <InputError :message="deleteError" />

        <section class="space-y-3 rounded-xl border bg-card p-4 shadow-xs">
            <p class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                <span class="text-3xl font-semibold tabular-nums"
                    >{{ result.yes }} {{ $t('tally.stances.yes') }} :
                    {{ result.no }} {{ $t('tally.stances.no') }}</span
                >
                <span class="text-sm text-muted-foreground"
                    >({{
                        $t('results.rest', {
                            abstain: result.abstain,
                            absent: result.absent,
                        })
                    }})</span
                >
            </p>
            <p class="font-medium" data-test="outcome">
                → {{ $t(`results.outcomes.${result.outcome}`) }}
                <span class="text-sm font-normal text-muted-foreground"
                    >({{ result.majorityRuleLabel }})</span
                >
            </p>
            <dl class="space-y-0.5 text-sm">
                <div v-if="result.subject">
                    <dt class="inline text-muted-foreground">
                        {{ $t('results.subject') }}:
                    </dt>
                    {{ ' ' }}
                    <dd class="inline">{{ result.subject }}</dd>
                </div>
                <div v-if="result.meaningYes">
                    <dt class="inline text-muted-foreground">
                        {{ $t('tally.stances.yes') }}:
                    </dt>
                    {{ ' ' }}
                    <dd class="inline">{{ result.meaningYes }}</dd>
                </div>
                <div v-if="result.meaningNo">
                    <dt class="inline text-muted-foreground">
                        {{ $t('tally.stances.no') }}:
                    </dt>
                    {{ ' ' }}
                    <dd class="inline">{{ result.meaningNo }}</dd>
                </div>
            </dl>
            <p class="text-xs text-muted-foreground">
                <a
                    v-if="result.source === 'openparldata'"
                    href="https://openparldata.ch"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="hover:underline"
                    >{{ $t('results.sources.openparldata') }}</a
                >
                <template v-else>{{ $t('results.sources.odata') }}</template>
            </p>
        </section>

        <section class="space-y-2 text-sm">
            <h2 class="font-medium">{{ $t('results.show.votes') }}</h2>
            <ul v-if="votes.length" data-test="linked-votes">
                <li v-for="vote in votes" :key="vote.id">
                    <Link
                        :href="routes.vote({ ...affairParams, vote: vote.id })"
                        class="underline underline-offset-4"
                        >{{ vote.title }}</Link
                    >
                </li>
            </ul>
            <p v-else class="text-muted-foreground">
                {{ $t('results.show.noVotes') }}
            </p>
            <p
                v-if="can.delete && votes.length > 0"
                id="delete-blocked"
                class="text-xs text-muted-foreground"
            >
                {{ $t('results.show.inUse') }}
            </p>
        </section>

        <section class="space-y-3">
            <h2 class="font-medium">{{ $t('results.show.groups') }}</h2>
            <div class="overflow-x-auto rounded-lg border">
                <table class="w-full text-sm" data-test="groups">
                    <thead
                        class="bg-muted/50 text-left text-xs text-muted-foreground"
                    >
                        <tr>
                            <th class="p-2 font-medium">
                                {{ $t('results.show.group') }}
                            </th>
                            <th class="p-2 text-right font-medium">
                                {{ $t('tally.stances.yes') }}
                            </th>
                            <th class="p-2 text-right font-medium">
                                {{ $t('tally.stances.no') }}
                            </th>
                            <th class="p-2 text-right font-medium">
                                {{ $t('tally.stances.abstain') }}
                            </th>
                            <th class="p-2 text-right font-medium">
                                {{ $t('results.show.others') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="tabular-nums">
                        <tr
                            v-for="group in groups"
                            :key="group.name"
                            class="border-t"
                        >
                            <th class="p-2 text-left font-normal">
                                <span
                                    v-if="group.color"
                                    class="mr-1 inline-block size-2 rounded-full"
                                    :style="{ backgroundColor: group.color }"
                                    aria-hidden="true"
                                />{{ group.name || $t('results.show.noGroup') }}
                            </th>
                            <td class="p-2 text-right">{{ group.yes }}</td>
                            <td class="p-2 text-right">{{ group.no }}</td>
                            <td class="p-2 text-right">{{ group.abstain }}</td>
                            <td class="p-2 text-right">{{ group.others }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="space-y-3">
            <h2 class="font-medium">{{ $t('results.show.members') }}</h2>
            <Input
                v-model="search"
                type="search"
                class="w-full sm:w-64"
                :placeholder="$t('results.search')"
                :aria-label="$t('results.search')"
            />
            <ul
                v-if="shown.length"
                class="grid rounded-lg border text-sm sm:grid-cols-2"
                data-test="decisions"
            >
                <li
                    v-for="row in shown"
                    :key="row.personId"
                    class="flex items-center justify-between gap-3 border-b p-2"
                >
                    <span class="min-w-0"
                        >{{ row.name }}
                        <span class="text-xs text-muted-foreground">{{
                            about(row)
                        }}</span></span
                    >
                    <span
                        class="shrink-0 rounded-full px-2 py-0.5 text-xs font-medium"
                        :class="CHIP[columnOf(row.decision)]"
                        >{{ $t(`results.decisions.${row.decision}`) }}</span
                    >
                </li>
            </ul>
            <p v-else class="text-sm text-muted-foreground" role="status">
                {{ $t('results.noRows') }}
            </p>
        </section>
    </div>

    <Dialog v-model:open="editOpen">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{{ $t('results.show.editTitle') }}</DialogTitle>
            </DialogHeader>
            <form class="space-y-4" @submit.prevent="save">
                <div class="grid gap-2">
                    <Label for="result-title">{{
                        $t('results.create.name')
                    }}</Label>
                    <Input
                        id="result-title"
                        v-model="form.title"
                        required
                        maxlength="255"
                    />
                    <InputError :message="form.errors.title" />
                </div>
                <div class="grid gap-2">
                    <Label for="result-majority">{{
                        $t('results.create.majorityRule')
                    }}</Label>
                    <NativeSelect
                        id="result-majority"
                        v-model="form.majority_rule"
                        :options="options.majorityRules"
                    />
                    <p class="text-xs text-muted-foreground">
                        {{ $t('results.create.majorityRuleHelp') }}
                    </p>
                    <InputError :message="form.errors.majority_rule" />
                </div>
                <DialogFooter>
                    <Button
                        type="submit"
                        :disabled="form.processing"
                        data-test="save-result"
                        >{{ $t('common.save') }}</Button
                    >
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
    <ConfirmDialog
        v-model:open="deleteOpen"
        :title="$t('results.show.deleteTitle')"
        :description="$t('results.show.deleteDescription')"
        :confirm-label="$t('common.delete')"
        @confirm="remove"
    />
</template>

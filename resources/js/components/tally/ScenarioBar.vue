<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    BadgeCheck,
    GitBranch,
    Lock,
    LockOpen,
    MessageSquare,
    MoreHorizontal,
    Pencil,
    Scale,
    Snowflake,
    Star,
    Trash2,
} from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import TextArea from '@/components/TextArea.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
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
import { useAffairRoutes } from '@/composables/useAffairRoutes';
import { formatDateTime } from '@/composables/useFormat';
import * as scenarioRoutes from '@/routes/workspaces/affairs/votes/scenarios';
import type {
    ScenarioDetail,
    ScenarioPermissions,
    ScenarioSummary,
    Stance,
} from '@/types';

const props = defineProps<{
    params: { workspace: string; affair: string; vote: string };
    scenario: ScenarioDetail;
    scenarios: ScenarioSummary[];
    can: ScenarioPermissions;
    parlGroups: { id: number; abbreviation: string }[];
    stances: Record<Stance, string>;
    /** The vote has its official result: nothing can be changed any more. */
    frozen: boolean;
}>();
// Setting the main scenario, locking and verifying is for members only and
// uses their routes directly.
const routes = useAffairRoutes();
const emit = defineEmits<{ compare: []; comment: [] }>();

const at = computed(() => ({ ...props.params, scenario: props.scenario.id }));
const options = { preserveScroll: true };
// Visits that land on another scenario must rebuild the page: Inertia keeps
// the component (and its state) for POST/DELETE visits by default.
const fresh = { preserveState: false };

const switchTo = (id: string | undefined) => {
    if (!id || id === props.scenario.id) return;
    const target = props.scenarios.find((s) => s.id === id);
    router.visit(
        target?.isMain
            ? routes.vote(props.params)
            : routes.scenario({ ...props.params, scenario: id }),
        fresh,
    );
};

// New scenario: empty, copy of this one, or from parl-group lines.
const createOpen = ref(false);
const create = reactive({
    name: '',
    mode: 'branch' as 'empty' | 'branch' | 'lines',
    lines: {} as Record<string, string>,
    errors: {} as Record<string, string>,
    processing: false,
});
const submitCreate = () => {
    router.post(
        routes.storeScenario(props.params),
        {
            name: create.name,
            branch_from: create.mode === 'branch' ? props.scenario.id : null,
            group_lines: create.mode === 'lines' ? create.lines : {},
        },
        {
            // On validation errors the dialog stays open with its input.
            preserveState: (page) =>
                Object.keys(page.props.errors ?? {}).length > 0,
            onStart: () => (create.processing = true),
            onFinish: () => (create.processing = false),
            onError: (errors) => (create.errors = errors),
            onSuccess: () => {
                createOpen.value = false;
                create.name = '';
            },
        },
    );
};

const renameOpen = ref(false);
const newName = ref(props.scenario.name);
const rename = () =>
    router.patch(
        routes.updateScenario(at.value),
        { name: newName.value },
        { ...options, onSuccess: () => (renameOpen.value = false) },
    );

const verifyOpen = ref(false);
const verifyComment = ref('');
const verify = () =>
    router.post(
        scenarioRoutes.verify(at.value).url,
        { comment: verifyComment.value },
        {
            ...options,
            onSuccess: () => (
                (verifyOpen.value = false),
                (verifyComment.value = '')
            ),
        },
    );

const deleteOpen = ref(false);
const post = (url: string) => router.post(url, {}, options);

// Delete: close the dialog at once, then load the main scenario afresh.
const remove = () => {
    deleteOpen.value = false;
    router.delete(routes.destroyScenario(at.value), fresh);
};
const stanceOptions = computed(() => ({ '': '–', ...props.stances }));
</script>

<template>
    <div
        class="flex flex-wrap items-center gap-2 rounded-lg border bg-card p-2"
        data-test="scenario-bar"
    >
        <label class="sr-only" for="scenario-select">{{
            $t('scenarios.label')
        }}</label>
        <NativeSelect
            id="scenario-select"
            class="w-auto min-w-40"
            :model-value="scenario.id"
            :options="
                Object.fromEntries(
                    scenarios.map((s) => [
                        s.id,
                        `${s.name}${s.isMain ? ' ★' : ''}${s.locked && !frozen ? ' 🔒' : ''}`,
                    ]),
                )
            "
            @update:model-value="switchTo"
        />
        <Badge v-if="scenario.isMain" variant="secondary"
            ><Star class="size-3" />{{ $t('scenarios.main') }}</Badge
        >
        <Badge v-if="scenario.parentName" variant="outline"
            ><GitBranch class="size-3" />{{
                $t('scenarios.branchOf', { name: scenario.parentName })
            }}</Badge
        >
        <Badge
            v-if="frozen"
            variant="outline"
            :title="$t('results.frozenHelp')"
            data-test="frozen"
            ><Snowflake class="size-3" />{{ $t('results.frozen') }}</Badge
        >
        <Badge
            v-else-if="scenario.locked"
            variant="outline"
            :title="scenario.lockedAt ? formatDateTime(scenario.lockedAt) : ''"
        >
            <Lock class="size-3" />{{
                $t('scenarios.lockedBy', { name: scenario.lockedBy ?? '?' })
            }}
        </Badge>
        <Badge
            v-if="scenario.verification"
            :variant="
                scenario.verification.outdated ? 'destructive' : 'secondary'
            "
            :title="scenario.verification.comment ?? ''"
            data-test="verification"
        >
            <BadgeCheck class="size-3" />
            {{
                $t(
                    scenario.verification.outdated
                        ? 'scenarios.verifiedOutdated'
                        : 'scenarios.verified',
                    {
                        name: scenario.verification.by ?? '?',
                        date: formatDateTime(scenario.verification.at),
                    },
                )
            }}
        </Badge>

        <div class="ml-auto flex items-center gap-1">
            <Button
                variant="outline"
                size="sm"
                :disabled="scenarios.length < 2"
                data-test="compare"
                @click="emit('compare')"
            >
                <Scale class="size-4" />{{ $t('scenarios.compare') }}
            </Button>
            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <Button
                        variant="outline"
                        size="icon"
                        :aria-label="$t('scenarios.actions')"
                        data-test="scenario-actions"
                        ><MoreHorizontal class="size-4"
                    /></Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    <DropdownMenuItem
                        v-if="can.comment"
                        data-test="comment-scenario"
                        @click="emit('comment')"
                    >
                        <MessageSquare class="size-4" />{{
                            $t('scenarios.comment')
                        }}
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        v-if="can.createScenario"
                        data-test="new-scenario"
                        @click="createOpen = true"
                        ><GitBranch class="size-4" />{{
                            $t('scenarios.new')
                        }}</DropdownMenuItem
                    >
                    <DropdownMenuItem
                        v-if="can.rename"
                        @click="
                            ((newName = scenario.name), (renameOpen = true))
                        "
                        ><Pencil class="size-4" />{{
                            $t('scenarios.rename')
                        }}</DropdownMenuItem
                    >
                    <DropdownMenuItem
                        v-if="can.setMain"
                        @click="post(scenarioRoutes.main(at).url)"
                        ><Star class="size-4" />{{
                            $t('scenarios.setMain')
                        }}</DropdownMenuItem
                    >
                    <DropdownMenuItem
                        v-if="can.verify"
                        @click="verifyOpen = true"
                        ><BadgeCheck class="size-4" />{{
                            $t('scenarios.verify')
                        }}</DropdownMenuItem
                    >
                    <DropdownMenuItem
                        v-if="can.lock"
                        @click="post(scenarioRoutes.lock(at).url)"
                        ><Lock class="size-4" />{{
                            $t('scenarios.lock')
                        }}</DropdownMenuItem
                    >
                    <DropdownMenuItem
                        v-if="can.unlock"
                        @click="post(scenarioRoutes.unlock(at).url)"
                        ><LockOpen class="size-4" />{{
                            $t('scenarios.unlock')
                        }}</DropdownMenuItem
                    >
                    <template v-if="can.delete">
                        <DropdownMenuSeparator />
                        <DropdownMenuItem
                            class="text-destructive"
                            @click="deleteOpen = true"
                            ><Trash2 class="size-4" />{{
                                $t('scenarios.delete')
                            }}</DropdownMenuItem
                        >
                    </template>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    </div>

    <Dialog v-model:open="createOpen">
        <DialogContent>
            <DialogHeader
                ><DialogTitle>{{
                    $t('scenarios.new')
                }}</DialogTitle></DialogHeader
            >
            <form class="space-y-4" @submit.prevent="submitCreate">
                <div class="grid gap-1">
                    <Label for="sc-name">{{ $t('scenarios.name') }}</Label>
                    <Input
                        id="sc-name"
                        v-model="create.name"
                        required
                        maxlength="100"
                        :placeholder="$t('scenarios.namePlaceholder')"
                    />
                    <InputError :message="create.errors.name" />
                </div>
                <fieldset class="grid gap-2 text-sm">
                    <legend class="mb-1 font-medium">
                        {{ $t('scenarios.startWith') }}
                    </legend>
                    <label class="flex items-center gap-2"
                        ><input
                            v-model="create.mode"
                            type="radio"
                            value="branch"
                        />
                        {{
                            $t('scenarios.modes.branch', {
                                name: scenario.name,
                            })
                        }}</label
                    >
                    <label class="flex items-center gap-2"
                        ><input
                            v-model="create.mode"
                            type="radio"
                            value="empty"
                        />
                        {{ $t('scenarios.modes.empty') }}</label
                    >
                    <label class="flex items-center gap-2"
                        ><input
                            v-model="create.mode"
                            type="radio"
                            value="lines"
                        />
                        {{ $t('scenarios.modes.lines') }}</label
                    >
                </fieldset>
                <div
                    v-if="create.mode === 'lines'"
                    class="grid gap-2 sm:grid-cols-2"
                >
                    <div
                        v-for="group in parlGroups"
                        :key="group.id"
                        class="grid gap-1"
                    >
                        <Label :for="`line-${group.id}`">{{
                            group.abbreviation
                        }}</Label>
                        <NativeSelect
                            :id="`line-${group.id}`"
                            v-model="create.lines[group.id]"
                            :options="stanceOptions"
                        />
                    </div>
                </div>
                <DialogFooter
                    ><Button
                        type="submit"
                        :disabled="create.processing"
                        data-test="create-scenario"
                        >{{ $t('scenarios.create') }}</Button
                    ></DialogFooter
                >
            </form>
        </DialogContent>
    </Dialog>

    <Dialog v-model:open="renameOpen">
        <DialogContent>
            <DialogHeader
                ><DialogTitle>{{
                    $t('scenarios.rename')
                }}</DialogTitle></DialogHeader
            >
            <form class="space-y-4" @submit.prevent="rename">
                <Input
                    v-model="newName"
                    required
                    maxlength="100"
                    :aria-label="$t('scenarios.name')"
                />
                <DialogFooter
                    ><Button type="submit">{{
                        $t('common.save')
                    }}</Button></DialogFooter
                >
            </form>
        </DialogContent>
    </Dialog>

    <Dialog v-model:open="verifyOpen">
        <DialogContent>
            <DialogHeader
                ><DialogTitle>{{
                    $t('scenarios.verify')
                }}</DialogTitle></DialogHeader
            >
            <form class="space-y-4" @submit.prevent="verify">
                <p class="text-sm text-muted-foreground">
                    {{ $t('scenarios.verifyHelp') }}
                </p>
                <div class="grid gap-1">
                    <Label for="verify-comment">{{
                        $t('scenarios.verifyComment')
                    }}</Label>
                    <TextArea
                        id="verify-comment"
                        v-model="verifyComment"
                        rows="3"
                        maxlength="1000"
                    />
                </div>
                <DialogFooter
                    ><Button type="submit" data-test="confirm-verify">{{
                        $t('scenarios.verify')
                    }}</Button></DialogFooter
                >
            </form>
        </DialogContent>
    </Dialog>

    <ConfirmDialog
        v-model:open="deleteOpen"
        :title="$t('scenarios.deleteTitle', { name: scenario.name })"
        :description="$t('scenarios.deleteDescription')"
        :confirm-label="$t('scenarios.delete')"
        @confirm="remove"
    />
</template>

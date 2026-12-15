<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import {
    BadgeCheck,
    GitBranch,
    Lock,
    LockOpen,
    MessageSquare,
    MoreHorizontal,
    Pencil,
    Star,
    Trash2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import InputError from '@/components/InputError.vue';
import TextArea from '@/components/TextArea.vue';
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
import * as scenarioRoutes from '@/routes/workspaces/affairs/votes/scenarios';
import type { ScenarioActions } from '@/types';

/** Everything one can do with one scenario: in the bar and in the list. */
const props = defineProps<{
    params: { workspace: string; affair: string; vote: string };
    scenario: { id: string; name: string; description: string | null };
    can: ScenarioActions;
    canCreate: boolean;
    canComment?: boolean;
    /** Come back to the list after deleting. */
    inList?: boolean;
}>();
const emit = defineEmits<{ comment: [] }>();
// Setting the main scenario, locking and verifying is for members only and
// uses their routes directly.
const routes = useAffairRoutes();

const at = computed(() => ({ ...props.params, scenario: props.scenario.id }));
const options = { preserveScroll: true };

const editOpen = ref(false);
const form = useForm({ name: '', description: '' });
const edit = () => {
    form.clearErrors();
    form.name = props.scenario.name;
    form.description = props.scenario.description ?? '';
    editOpen.value = true;
};
const save = () =>
    form.patch(routes.updateScenario(at.value), {
        ...options,
        onSuccess: () => (editOpen.value = false),
    });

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

// Delete: close the dialog at once, then load the main scenario or the list
// afresh (Inertia would keep the state of the page otherwise).
const remove = () => {
    deleteOpen.value = false;
    router.delete(routes.destroyScenario(at.value), {
        data: { list: props.inList },
        preserveState: false,
    });
};
const actions = computed(() => ({
    update: props.can.update,
    setMain: props.can.setMain,
    verify: props.can.verify,
    lock: props.can.lock,
    unlock: props.can.unlock,
    delete: props.can.delete,
}));
const hasActions = computed(
    () =>
        props.canCreate ||
        props.canComment ||
        Object.values(actions.value).some(Boolean),
);
</script>

<template>
    <DropdownMenu v-if="hasActions">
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
                v-if="canComment"
                data-test="comment-scenario"
                @click="emit('comment')"
            >
                <MessageSquare class="size-4" />{{ $t('scenarios.comment') }}
            </DropdownMenuItem>
            <DropdownMenuItem
                v-if="canCreate"
                data-test="new-scenario"
                @click="
                    router.visit(routes.createScenario(params, scenario.id))
                "
                ><GitBranch class="size-4" />{{
                    $t(inList ? 'scenarios.useAsStart' : 'scenarios.new')
                }}</DropdownMenuItem
            >
            <DropdownMenuItem
                v-if="can.update"
                data-test="edit-scenario"
                @click="edit"
                ><Pencil class="size-4" />{{
                    $t('common.edit')
                }}</DropdownMenuItem
            >
            <DropdownMenuItem
                v-if="can.setMain"
                @click="post(scenarioRoutes.main(at).url)"
                ><Star class="size-4" />{{
                    $t('scenarios.setMain')
                }}</DropdownMenuItem
            >
            <DropdownMenuItem v-if="can.verify" @click="verifyOpen = true"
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

    <Dialog v-model:open="editOpen">
        <DialogContent>
            <DialogHeader
                ><DialogTitle>{{
                    $t('scenarios.edit')
                }}</DialogTitle></DialogHeader
            >
            <form class="space-y-4" @submit.prevent="save">
                <div class="grid gap-1">
                    <Label for="edit-name">{{ $t('scenarios.name') }}</Label>
                    <Input
                        id="edit-name"
                        v-model="form.name"
                        required
                        maxlength="100"
                    />
                    <InputError :message="form.errors.name" />
                </div>
                <div class="grid gap-1">
                    <Label for="edit-description">{{
                        $t('scenarios.description')
                    }}</Label>
                    <TextArea
                        id="edit-description"
                        v-model="form.description"
                        rows="3"
                        maxlength="500"
                        :placeholder="$t('scenarios.descriptionPlaceholder')"
                    />
                    <InputError :message="form.errors.description" />
                </div>
                <DialogFooter
                    ><Button
                        type="submit"
                        :disabled="form.processing"
                        data-test="save-scenario"
                        >{{ $t('common.save') }}</Button
                    ></DialogFooter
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

<script setup lang="ts">
import { Form, Head, router, setLayoutProps } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDate } from '@/composables/useFormat';
import { t } from '@/i18n';
import { show } from '@/routes/workspaces';
import {
    destroy as revokeInvitation,
    store as storeInvitation,
} from '@/routes/workspaces/invitations';
import {
    destroy as removeMember,
    index,
    update as updateMember,
} from '@/routes/workspaces/members';
import type { WorkspaceRole } from '@/types';

type Member = {
    id: number;
    name: string;
    email: string;
    organisation: string | null;
    role: WorkspaceRole;
    joinedAt: string;
    isSelf: boolean;
};

type Invitation = {
    id: string;
    email: string;
    role: WorkspaceRole;
    invitedBy: string | null;
    expiresAt: string;
};

const props = defineProps<{
    workspace: { name: string; slug: string };
    members: Member[];
    invitations: Invitation[];
    roles: Record<WorkspaceRole, string>;
    assignableRoles: WorkspaceRole[];
    can: { invite: boolean; manage: boolean };
}>();

setLayoutProps({
    breadcrumbs: [
        { title: props.workspace.name, href: show(props.workspace.slug) },
        { title: t('nav.members'), href: index(props.workspace.slug) },
    ],
});

const inviteRoles = computed(() =>
    Object.fromEntries(
        props.assignableRoles.map((role) => [role, props.roles[role]]),
    ),
);

const defaultInviteRole = computed<WorkspaceRole>(() =>
    props.assignableRoles.includes('editor')
        ? 'editor'
        : (props.assignableRoles[0] ?? 'viewer'),
);

const changeRole = (member: Member, role: string | undefined) => {
    if (!role || role === member.role) {
        return;
    }

    router.patch(
        updateMember({ workspace: props.workspace.slug, member: member.id })
            .url,
        { role },
        { preserveScroll: true },
    );
};

const memberToRemove = ref<Member | null>(null);
const removeOpen = computed({
    get: () => memberToRemove.value !== null,
    set: (open: boolean) => {
        if (!open) {
            memberToRemove.value = null;
        }
    },
});

const confirmRemove = () => {
    const member = memberToRemove.value;

    if (!member) {
        return;
    }

    router.delete(
        removeMember({ workspace: props.workspace.slug, member: member.id })
            .url,
        {
            preserveScroll: true,
            onFinish: () => (memberToRemove.value = null),
        },
    );
};

const revoke = (invitation: Invitation) => {
    router.delete(
        revokeInvitation({
            workspace: props.workspace.slug,
            invitation: invitation.id,
        }).url,
        { preserveScroll: true },
    );
};
</script>

<template>
    <Head :title="$t('workspaces.members.pageTitle')" />

    <div class="mx-auto flex w-full max-w-4xl flex-col gap-10 p-4 md:p-6">
        <section>
            <Heading
                :title="$t('workspaces.members.heading')"
                :description="$t('workspaces.members.description')"
            />

            <ul class="divide-y rounded-lg border" data-test="member-list">
                <li
                    v-for="member in members"
                    :key="member.id"
                    class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center"
                >
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-medium">
                            {{ member.name }}
                            <Badge
                                v-if="member.isSelf"
                                variant="outline"
                                class="ml-1"
                            >
                                {{ $t('workspaces.members.you') }}
                            </Badge>
                        </p>
                        <p class="truncate text-sm text-muted-foreground">
                            {{ member.email
                            }}<template v-if="member.organisation">
                                · {{ member.organisation }}</template
                            >
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{
                                $t('workspaces.members.joinedAt', {
                                    date: formatDate(member.joinedAt),
                                })
                            }}
                        </p>
                    </div>

                    <div class="flex items-center gap-2">
                        <template v-if="can.manage">
                            <Label :for="`role-${member.id}`" class="sr-only">
                                {{
                                    $t('workspaces.members.changeRole', {
                                        name: member.name,
                                    })
                                }}
                            </Label>
                            <NativeSelect
                                :id="`role-${member.id}`"
                                class="w-40"
                                :options="roles"
                                :model-value="member.role"
                                @update:model-value="
                                    (role) => changeRole(member, role)
                                "
                            />
                        </template>
                        <Badge v-else variant="secondary">{{
                            roles[member.role]
                        }}</Badge>

                        <Button
                            v-if="can.manage || member.isSelf"
                            variant="ghost"
                            size="sm"
                            class="text-destructive"
                            @click="memberToRemove = member"
                        >
                            {{
                                member.isSelf
                                    ? $t('workspaces.members.leave')
                                    : $t('workspaces.members.remove')
                            }}
                        </Button>
                    </div>
                </li>
            </ul>
        </section>

        <section v-if="can.invite" class="space-y-6">
            <Heading
                variant="small"
                :title="$t('workspaces.invite.heading')"
                :description="$t('workspaces.invite.description')"
            />

            <Form
                v-bind="storeInvitation.form(workspace.slug)"
                reset-on-success
                :options="{ preserveScroll: true }"
                class="flex flex-col gap-4 sm:flex-row sm:items-start"
                v-slot="{ errors, processing }"
            >
                <div class="grid flex-1 gap-2">
                    <Label for="invite-email" class="sr-only">{{
                        $t('fields.email')
                    }}</Label>
                    <Input
                        id="invite-email"
                        name="email"
                        type="email"
                        required
                        autocomplete="off"
                        :placeholder="$t('fields.emailPlaceholder')"
                    />
                    <InputError :message="errors.email" />
                </div>
                <div class="grid gap-2 sm:w-44">
                    <Label for="invite-role" class="sr-only">
                        {{ $t('workspaces.members.role') }}
                    </Label>
                    <NativeSelect
                        id="invite-role"
                        name="role"
                        :options="inviteRoles"
                        :model-value="defaultInviteRole"
                    />
                    <InputError :message="errors.role" />
                </div>
                <Button
                    type="submit"
                    :disabled="processing"
                    data-test="send-invitation"
                >
                    {{ $t('workspaces.invite.submit') }}
                </Button>
            </Form>

            <div class="space-y-3">
                <h3 class="text-sm font-medium">
                    {{ $t('workspaces.pending.heading') }}
                </h3>
                <p
                    v-if="invitations.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    {{ $t('workspaces.pending.empty') }}
                </p>
                <ul v-else class="divide-y rounded-lg border">
                    <li
                        v-for="invitation in invitations"
                        :key="invitation.id"
                        class="flex flex-col gap-2 p-4 sm:flex-row sm:items-center"
                    >
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-medium">
                                {{ invitation.email }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ roles[invitation.role] }} ·
                                {{
                                    $t('workspaces.pending.expiresAt', {
                                        date: formatDate(invitation.expiresAt),
                                    })
                                }}
                                <template v-if="invitation.invitedBy">
                                    ·
                                    {{
                                        $t('workspaces.pending.invitedBy', {
                                            name: invitation.invitedBy,
                                        })
                                    }}
                                </template>
                            </p>
                        </div>
                        <Button
                            variant="ghost"
                            size="sm"
                            @click="revoke(invitation)"
                        >
                            {{ $t('workspaces.pending.revoke') }}
                        </Button>
                    </li>
                </ul>
            </div>
        </section>

        <Dialog v-model:open="removeOpen">
            <DialogContent v-if="memberToRemove">
                <DialogHeader class="space-y-3">
                    <DialogTitle>
                        {{
                            memberToRemove.isSelf
                                ? $t('workspaces.members.leaveTitle')
                                : $t('workspaces.members.removeTitle', {
                                      name: memberToRemove.name,
                                  })
                        }}
                    </DialogTitle>
                    <DialogDescription>
                        {{
                            memberToRemove.isSelf
                                ? $t('workspaces.members.leaveDescription')
                                : $t('workspaces.members.removeDescription')
                        }}
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary">{{
                            $t('common.cancel')
                        }}</Button>
                    </DialogClose>
                    <Button
                        variant="destructive"
                        data-test="confirm-remove"
                        @click="confirmRemove"
                    >
                        {{
                            memberToRemove.isSelf
                                ? $t('workspaces.members.leave')
                                : $t('workspaces.members.remove')
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>

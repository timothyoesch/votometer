<script setup lang="ts">
import { Form, Head, router, setLayoutProps } from '@inertiajs/vue3';
import type { Page } from '@inertiajs/core';
import { Check, Copy, Link2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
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
    link as invitationLink,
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
    verified: boolean;
};

type Invitation = {
    id: string;
    email: string;
    role: WorkspaceRole;
    invitedBy: string | null;
    expiresAt: string;
    canCopyLink: boolean;
};

/** Flashed after inviting, and with a copied link (D-092). */
type InvitationFlash = {
    id: string;
    email: string;
    role: WorkspaceRole;
    expiresAt: string;
    url?: string;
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

// Owners need a confirmed address (D-092).
const rolesFor = (member: Member) =>
    member.verified || member.role === 'owner'
        ? props.roles
        : Object.fromEntries(
              Object.entries(props.roles).filter(([role]) => role !== 'owner'),
          );

const changeRole = (member: Member, role: string | undefined) => {
    if (!role || role === member.role) {
        return;
    }

    router.patch(
        updateMember({ workspace: props.workspace.slug, member: member.id })
            .url,
        { role },
        {
            preserveScroll: true,
            onError: (errors) => errors.role && toast.error(errors.role),
        },
    );
};

// --- Copied invitation links (D-092) -------------------------------------------
/** The invitation just sent: offer its link in case the e-mail doesn't arrive. */
const sent = ref<InvitationFlash | null>(null);
/** A copied link, shown once. */
const copiedLink = ref<InvitationFlash | null>(null);
const copied = ref(false);
const linkDialogOpen = computed({
    get: () => sent.value !== null || copiedLink.value !== null,
    set: (open: boolean) => {
        if (!open) {
            sent.value = null;
            copiedLink.value = null;
        }
    },
});

const onInvited = (page: Page) => {
    sent.value = (page.flash?.invitationSent as InvitationFlash) ?? null;
};

const requestLink = (invitationId: string) => {
    router.post(
        invitationLink({
            workspace: props.workspace.slug,
            invitation: invitationId,
        }).url,
        {},
        {
            preserveScroll: true,
            onSuccess: (page) => {
                copied.value = false;
                sent.value = null;
                copiedLink.value =
                    (page.flash?.invitationLink as InvitationFlash) ?? null;
            },
            onError: (errors) =>
                errors.invitation && toast.error(errors.invitation),
        },
    );
};

const copyLink = async () => {
    if (!copiedLink.value?.url) return;
    try {
        await navigator.clipboard.writeText(copiedLink.value.url);
        copied.value = true;
    } catch {
        // No clipboard access: the field is selectable.
    }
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
                            <Badge
                                v-if="!member.verified"
                                variant="outline"
                                class="ml-1 text-amber-700 dark:text-amber-400"
                                :title="$t('workspaces.members.unverifiedHelp')"
                                data-test="member-unverified"
                            >
                                {{ $t('workspaces.members.unverified') }}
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
                                :options="rolesFor(member)"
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
                @success="onInvited"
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
                        <div class="flex items-center gap-1">
                            <Button
                                v-if="invitation.canCopyLink"
                                variant="ghost"
                                size="sm"
                                :data-test="`copy-invitation-link-${invitation.id}`"
                                @click="requestLink(invitation.id)"
                            >
                                <Link2 class="size-4" />
                                {{ $t('workspaces.link.copy') }}
                            </Button>
                            <Button
                                variant="ghost"
                                size="sm"
                                @click="revoke(invitation)"
                            >
                                {{ $t('workspaces.pending.revoke') }}
                            </Button>
                        </div>
                    </li>
                </ul>
            </div>
        </section>

        <Dialog v-model:open="linkDialogOpen">
            <DialogContent>
                <div
                    v-if="copiedLink?.url"
                    class="space-y-4"
                    data-test="invitation-link"
                >
                    <DialogHeader class="space-y-3">
                        <DialogTitle>{{
                            $t('workspaces.link.title')
                        }}</DialogTitle>
                        <DialogDescription>{{
                            $t('workspaces.link.description', {
                                email: copiedLink.email,
                                date: formatDate(copiedLink.expiresAt),
                            })
                        }}</DialogDescription>
                    </DialogHeader>
                    <div class="flex gap-2">
                        <Input
                            :model-value="copiedLink.url"
                            readonly
                            class="font-mono text-xs"
                            :aria-label="$t('workspaces.link.title')"
                            @focus="
                                (event: FocusEvent) =>
                                    (event.target as HTMLInputElement).select()
                            "
                        />
                        <Button
                            type="button"
                            data-test="copy-link"
                            @click="copyLink"
                        >
                            <component
                                :is="copied ? Check : Copy"
                                class="size-4"
                            />
                            {{
                                $t(
                                    copied
                                        ? 'workspaces.link.copied'
                                        : 'workspaces.link.copyButton',
                                )
                            }}
                        </Button>
                    </div>
                    <p class="text-sm text-muted-foreground">
                        {{ $t('workspaces.link.warning') }}
                    </p>
                    <DialogFooter>
                        <DialogClose as-child>
                            <Button variant="secondary">{{
                                $t('common.close')
                            }}</Button>
                        </DialogClose>
                    </DialogFooter>
                </div>

                <div
                    v-else-if="sent"
                    class="space-y-4"
                    data-test="invitation-sent"
                >
                    <DialogHeader class="space-y-3">
                        <DialogTitle>{{
                            $t('workspaces.link.sentTitle')
                        }}</DialogTitle>
                        <DialogDescription>{{
                            $t('workspaces.link.sentDescription', {
                                email: sent.email,
                            })
                        }}</DialogDescription>
                    </DialogHeader>
                    <p
                        v-if="sent.role === 'owner'"
                        class="text-sm text-muted-foreground"
                    >
                        {{ $t('workspaces.link.noLinkForOwners') }}
                    </p>
                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button variant="secondary">{{
                                $t('common.close')
                            }}</Button>
                        </DialogClose>
                        <Button
                            v-if="sent.role !== 'owner'"
                            data-test="sent-copy-link"
                            @click="requestLink(sent.id)"
                        >
                            <Link2 class="size-4" />
                            {{ $t('workspaces.link.copy') }}
                        </Button>
                    </DialogFooter>
                </div>
            </DialogContent>
        </Dialog>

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

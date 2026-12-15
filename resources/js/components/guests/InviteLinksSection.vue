<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { Check, Copy, Plus } from '@lucide/vue';
import { ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDate, formatDateTime } from '@/composables/useFormat';
import { t } from '@/i18n';
import { ban, unban } from '@/routes/workspaces/affairs/guests';
import { destroy, store } from '@/routes/workspaces/affairs/invite-links';
import type { GuestItem, InviteLinkItem } from '@/types';

/**
 * Invite links of an affair and the guests who joined through them
 * (PLAN.md §7.4). Editors only.
 */
const props = defineProps<{
    params: { workspace: string; affair: string };
    links: InviteLinkItem[];
}>();

const options = { preserveScroll: true, only: ['inviteLinks'] };

// --- New link: the form, then the link itself (shown once) -------------------
const dialog = ref(false);
const url = ref<string | null>(null);
const copied = ref(false);
const form = useForm({
    label: '',
    role: 'editor',
    max_uses: '',
    expires_on: '',
});
const roles = {
    editor: t('guests.roles.editor'),
    viewer: t('guests.roles.viewer'),
};

const openDialog = () => {
    form.reset();
    form.clearErrors();
    url.value = null;
    copied.value = false;
    dialog.value = true;
};
const create = () =>
    form
        .transform((data) => ({
            ...data,
            max_uses: data.max_uses || null,
            expires_on: data.expires_on || null,
        }))
        .post(store(props.params).url, {
            ...options,
            onSuccess: (page) => {
                url.value = (page.flash?.inviteUrl as string) ?? null;
            },
        });
const copy = async () => {
    if (!url.value) return;
    try {
        await navigator.clipboard.writeText(url.value);
        copied.value = true;
    } catch {
        // No clipboard access: the field is selectable.
    }
};

// --- Revoke, ban ------------------------------------------------------------
const toRevoke = ref<InviteLinkItem | null>(null);
const toBan = ref<GuestItem | null>(null);
const revoke = () => {
    if (toRevoke.value)
        router.delete(
            destroy({ ...props.params, inviteLink: toRevoke.value.id }).url,
            { ...options, onFinish: () => (toRevoke.value = null) },
        );
};
const banGuest = () => {
    if (toBan.value)
        router.post(
            ban({ ...props.params, guest: toBan.value.id }).url,
            {},
            { ...options, onFinish: () => (toBan.value = null) },
        );
};
const unbanGuest = (guest: GuestItem) =>
    router.post(unban({ ...props.params, guest: guest.id }).url, {}, options);
</script>

<template>
    <section class="space-y-3" data-test="invite-links">
        <div class="flex items-start justify-between gap-4">
            <div class="space-y-0.5">
                <h2 class="font-medium">{{ $t('guests.heading') }}</h2>
                <p class="max-w-prose text-sm text-muted-foreground">
                    {{ $t('guests.description') }}
                </p>
            </div>
            <Button
                size="sm"
                variant="outline"
                class="shrink-0"
                data-test="new-invite-link"
                @click="openDialog"
            >
                <Plus class="size-4" />{{ $t('guests.new') }}
            </Button>
        </div>

        <p
            v-if="links.length === 0"
            class="rounded-lg border border-dashed p-4 text-sm text-muted-foreground"
        >
            {{ $t('guests.empty') }}
        </p>
        <article
            v-for="link in links"
            :key="link.id"
            class="rounded-lg border"
            data-test="invite-link"
        >
            <header class="flex flex-wrap items-center gap-2 p-3">
                <div class="min-w-0 flex-1 space-y-0.5">
                    <h3 class="flex flex-wrap items-center gap-2 font-medium">
                        {{ link.label }}
                        <Badge variant="outline">{{
                            $t(`guests.roles.${link.role}`)
                        }}</Badge>
                        <Badge
                            v-if="link.status !== 'open'"
                            variant="secondary"
                            >{{ $t(`guests.status.${link.status}`) }}</Badge
                        >
                    </h3>
                    <p class="text-xs text-muted-foreground">
                        {{
                            link.maxUses === null
                                ? $t(
                                      'guests.uses',
                                      { count: link.useCount },
                                      link.useCount,
                                  )
                                : $t('guests.usesOf', {
                                      count: link.useCount,
                                      max: link.maxUses,
                                  })
                        }}
                        <template v-if="link.expiresAt">
                            ·
                            {{
                                $t('guests.expires', {
                                    date: formatDate(link.expiresAt),
                                })
                            }}
                        </template>
                        <template v-if="link.createdBy">
                            ·
                            {{
                                $t('guests.createdBy', { name: link.createdBy })
                            }}
                        </template>
                    </p>
                </div>
                <Button
                    v-if="link.status !== 'revoked'"
                    size="sm"
                    variant="ghost"
                    class="text-muted-foreground hover:text-destructive"
                    data-test="revoke-link"
                    @click="toRevoke = link"
                >
                    {{ $t('guests.revoke') }}
                </Button>
            </header>
            <ul v-if="link.guests.length" class="divide-y border-t text-sm">
                <li
                    v-for="guest in link.guests"
                    :key="guest.id"
                    class="flex items-center gap-3 px-3 py-2"
                    data-test="guest"
                >
                    <div class="min-w-0 flex-1">
                        <span :class="{ 'line-through': guest.banned }">{{
                            guest.name
                        }}</span>
                        <span class="block text-xs text-muted-foreground">
                            <template v-if="guest.claimed">{{
                                $t('guests.claimedBy', {
                                    name: guest.claimedBy ?? '?',
                                })
                            }}</template>
                            <template v-else-if="guest.lastSeenAt">{{
                                $t('guests.lastSeen', {
                                    date: formatDateTime(guest.lastSeenAt),
                                })
                            }}</template>
                        </span>
                    </div>
                    <template v-if="!guest.claimed">
                        <Button
                            v-if="guest.banned"
                            size="sm"
                            variant="ghost"
                            data-test="unban"
                            @click="unbanGuest(guest)"
                            >{{ $t('guests.unban') }}</Button
                        >
                        <Button
                            v-else-if="link.status !== 'revoked'"
                            size="sm"
                            variant="ghost"
                            class="text-muted-foreground hover:text-destructive"
                            data-test="ban"
                            @click="toBan = guest"
                            >{{ $t('guests.ban') }}</Button
                        >
                    </template>
                </li>
            </ul>
        </article>
    </section>

    <Dialog v-model:open="dialog">
        <DialogContent>
            <div v-if="url" class="space-y-4" data-test="invite-url">
                <DialogHeader>
                    <DialogTitle>{{ $t('guests.created.title') }}</DialogTitle>
                    <DialogDescription>{{
                        $t('guests.created.description')
                    }}</DialogDescription>
                </DialogHeader>
                <div class="flex gap-2">
                    <Input
                        :model-value="url"
                        readonly
                        class="font-mono text-xs"
                        :aria-label="$t('guests.created.title')"
                        @focus="
                            (event: FocusEvent) =>
                                (event.target as HTMLInputElement).select()
                        "
                    />
                    <Button type="button" data-test="copy-link" @click="copy">
                        <component :is="copied ? Check : Copy" class="size-4" />
                        {{
                            $t(
                                copied
                                    ? 'guests.created.copied'
                                    : 'guests.created.copy',
                            )
                        }}
                    </Button>
                </div>
                <DialogFooter>
                    <Button variant="secondary" @click="dialog = false">{{
                        $t('common.close')
                    }}</Button>
                </DialogFooter>
            </div>

            <form v-else class="space-y-4" @submit.prevent="create">
                <DialogHeader>
                    <DialogTitle>{{ $t('guests.new') }}</DialogTitle>
                    <DialogDescription>{{
                        $t('guests.form.warning')
                    }}</DialogDescription>
                </DialogHeader>
                <div class="grid gap-1">
                    <Label for="link-label">{{
                        $t('guests.form.label')
                    }}</Label>
                    <Input
                        id="link-label"
                        v-model="form.label"
                        required
                        maxlength="100"
                        :placeholder="$t('guests.form.labelPlaceholder')"
                    />
                    <InputError :message="form.errors.label" />
                </div>
                <div class="grid gap-1">
                    <Label for="link-role">{{ $t('guests.form.role') }}</Label>
                    <NativeSelect
                        id="link-role"
                        v-model="form.role"
                        :options="roles"
                    />
                    <p class="text-xs text-muted-foreground">
                        {{ $t(`guests.form.roleHelp.${form.role}`) }}
                    </p>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="grid content-start gap-1">
                        <Label for="link-max">{{
                            $t('guests.form.maxUses')
                        }}</Label>
                        <Input
                            id="link-max"
                            v-model="form.max_uses"
                            type="number"
                            min="1"
                            max="1000"
                            :placeholder="$t('guests.form.unlimited')"
                        />
                        <InputError :message="form.errors.max_uses" />
                    </div>
                    <div class="grid content-start gap-1">
                        <Label for="link-expires">{{
                            $t('guests.form.expiresOn')
                        }}</Label>
                        <Input
                            id="link-expires"
                            v-model="form.expires_on"
                            type="date"
                        />
                        <InputError :message="form.errors.expires_on" />
                    </div>
                </div>
                <p class="text-xs text-muted-foreground">
                    {{ $t('guests.form.limitsHelp') }}
                </p>
                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="secondary"
                        @click="dialog = false"
                        >{{ $t('common.cancel') }}</Button
                    >
                    <Button
                        type="submit"
                        :disabled="form.processing"
                        data-test="create-invite-link"
                        >{{ $t('guests.form.submit') }}</Button
                    >
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <ConfirmDialog
        :open="toRevoke !== null"
        :title="$t('guests.revokeTitle', { label: toRevoke?.label ?? '' })"
        :description="$t('guests.revokeDescription')"
        :confirm-label="$t('guests.revoke')"
        @update:open="(open) => !open && (toRevoke = null)"
        @confirm="revoke"
    />
    <ConfirmDialog
        :open="toBan !== null"
        :title="$t('guests.banTitle', { name: toBan?.name ?? '' })"
        :description="$t('guests.banDescription')"
        :confirm-label="$t('guests.ban')"
        @update:open="(open) => !open && (toBan = null)"
        @confirm="banGuest"
    />
</template>

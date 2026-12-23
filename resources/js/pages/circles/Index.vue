<script setup lang="ts">
import { Head, Link, router, setLayoutProps } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2, X } from '@lucide/vue';
import { ref } from 'vue';
import CircleDialog from '@/components/circles/CircleDialog.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import Heading from '@/components/Heading.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { t } from '@/i18n';
import { show as agreement } from '@/routes/committee-agreement';
import { edit as security } from '@/routes/security';
import { show } from '@/routes/workspaces';
import { destroy, index } from '@/routes/workspaces/circles';
import circleMembers from '@/routes/workspaces/circles/members';
import type { SearchableOption } from '@/lib/search';
import type { CircleCommitteeOption, CircleItem, CircleMember } from '@/types';

const props = defineProps<{
    workspace: { name: string; slug: string };
    circles: CircleItem[];
    own: { inCircle: boolean; agreement: boolean; twoFactor: boolean };
    options: {
        committees: CircleCommitteeOption[];
        members: SearchableOption[];
    } | null;
    can: { manage: boolean };
}>();

setLayoutProps({
    breadcrumbs: [
        { title: props.workspace.name, href: show(props.workspace.slug) },
        { title: t('nav.circles'), href: index(props.workspace.slug) },
    ],
});

const status = (member: CircleMember) =>
    !member.agreement
        ? 'agreement'
        : !member.twoFactor
          ? 'twoFactor'
          : 'active';

// Create and edit share the dialog.
const dialogOpen = ref(false);
const editing = ref<CircleItem | null>(null);
const openDialog = (circle: CircleItem | null) => {
    editing.value = circle;
    dialogOpen.value = true;
};

const toDelete = ref<CircleItem | null>(null);
const confirmDelete = ref(false);
const askDelete = (circle: CircleItem) => {
    toDelete.value = circle;
    confirmDelete.value = true;
};
const deleteCircle = () => {
    if (!toDelete.value) return;
    router.delete(
        destroy({ workspace: props.workspace.slug, circle: toDelete.value.id })
            .url,
        { preserveScroll: true, onFinish: () => (confirmDelete.value = false) },
    );
};

// One «add person» choice per Kreis.
const adding = ref<Record<string, string>>({});
const candidates = (circle: CircleItem) =>
    (props.options?.members ?? []).filter(
        (o) => !circle.members.some((m) => String(m.id) === o.value),
    );
const addMember = (circle: CircleItem) => {
    const userId = adding.value[circle.id];
    if (!userId) return;
    router.post(
        circleMembers.store({
            workspace: props.workspace.slug,
            circle: circle.id,
        }).url,
        { user_id: Number(userId) },
        {
            preserveScroll: true,
            onSuccess: () => (adding.value[circle.id] = ''),
        },
    );
};
const removeMember = (circle: CircleItem, member: CircleMember) =>
    router.delete(
        circleMembers.destroy({
            workspace: props.workspace.slug,
            circle: circle.id,
            member: member.id,
        }).url,
        { preserveScroll: true },
    );
</script>

<template>
    <Head :title="$t('circles.pageTitle')" />

    <div class="mx-auto flex w-full max-w-4xl flex-col gap-6 p-4 md:p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                :title="$t('circles.heading')"
                :description="
                    can.manage
                        ? $t('circles.description')
                        : $t('circles.descriptionMember')
                "
            />
            <Button
                v-if="can.manage"
                data-test="new-circle"
                @click="openDialog(null)"
            >
                <Plus /> {{ $t('circles.new') }}
            </Button>
        </div>

        <section
            v-if="own.inCircle"
            class="space-y-2 rounded-lg border p-4"
            data-test="own-access"
        >
            <h2 class="text-sm font-medium">{{ $t('circles.own.title') }}</h2>
            <p
                v-if="own.agreement && own.twoFactor"
                class="text-sm text-muted-foreground"
            >
                {{ $t('circles.own.active') }}
            </p>
            <div v-else class="flex flex-wrap gap-2">
                <Button v-if="!own.agreement" size="sm" as-child>
                    <Link :href="agreement()">{{
                        $t('circles.own.agreement')
                    }}</Link>
                </Button>
                <Button
                    v-if="!own.twoFactor"
                    size="sm"
                    variant="secondary"
                    as-child
                >
                    <Link :href="security()">{{
                        $t('circles.own.twoFactor')
                    }}</Link>
                </Button>
            </div>
        </section>

        <p
            v-if="circles.length === 0"
            class="text-sm text-muted-foreground"
            data-test="no-circles"
        >
            {{ can.manage ? $t('circles.empty') : $t('circles.emptyMember') }}
        </p>

        <article
            v-for="circle in circles"
            :key="circle.id"
            class="space-y-4 rounded-lg border p-4"
            :data-test="`circle-${circle.id}`"
        >
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div class="space-y-2">
                    <h2 class="font-medium">{{ circle.name }}</h2>
                    <div class="flex flex-wrap gap-1">
                        <Badge
                            v-for="committee in circle.committees"
                            :key="committee.id"
                            variant="outline"
                            :class="{
                                'text-muted-foreground line-through':
                                    !committee.active,
                            }"
                            :title="
                                committee.active
                                    ? committee.name
                                    : `${committee.name} (${$t('circles.formerShort')})`
                            "
                            >{{ committee.abbreviation }}</Badge
                        >
                    </div>
                </div>
                <div v-if="can.manage" class="flex gap-1">
                    <Button
                        size="icon"
                        variant="ghost"
                        :aria-label="$t('circles.edit')"
                        data-test="edit-circle"
                        @click="openDialog(circle)"
                    >
                        <Pencil />
                    </Button>
                    <Button
                        size="icon"
                        variant="ghost"
                        :aria-label="$t('common.delete')"
                        data-test="delete-circle"
                        @click="askDelete(circle)"
                    >
                        <Trash2 />
                    </Button>
                </div>
            </div>

            <div class="space-y-2">
                <h3 class="text-sm font-medium">{{ $t('circles.members') }}</h3>
                <p
                    v-if="circle.members.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    {{ $t('circles.noMembers') }}
                </p>
                <ul v-else class="divide-y rounded-md border">
                    <li
                        v-for="member in circle.members"
                        :key="member.id"
                        class="flex items-center justify-between gap-3 px-3 py-2 text-sm"
                        :data-test="`member-${member.id}`"
                    >
                        <span>{{ member.name }}</span>
                        <span class="flex items-center gap-2">
                            <span
                                class="rounded-full px-2 py-0.5 text-xs font-medium"
                                :class="
                                    status(member) === 'active'
                                        ? 'bg-emerald-100 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200'
                                        : 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200'
                                "
                                data-test="member-status"
                                >{{
                                    $t(`circles.status.${status(member)}`)
                                }}</span
                            >
                            <Button
                                v-if="can.manage"
                                size="icon"
                                variant="ghost"
                                class="size-7"
                                :aria-label="$t('circles.remove')"
                                data-test="remove-member"
                                @click="removeMember(circle, member)"
                            >
                                <X />
                            </Button>
                        </span>
                    </li>
                </ul>

                <form
                    v-if="can.manage && options"
                    class="flex flex-wrap items-center gap-2"
                    @submit.prevent="addMember(circle)"
                >
                    <SearchableSelect
                        v-model="adding[circle.id]"
                        class="w-full sm:w-72"
                        :options="candidates(circle)"
                        :placeholder="$t('circles.addMemberPlaceholder')"
                    />
                    <Button
                        type="submit"
                        size="sm"
                        variant="secondary"
                        :disabled="!adding[circle.id]"
                        data-test="add-member"
                    >
                        {{ $t('circles.add') }}
                    </Button>
                </form>
                <p v-if="can.manage" class="text-xs text-muted-foreground">
                    {{ $t('circles.selfNotice') }}
                </p>
            </div>
        </article>

        <CircleDialog
            v-if="options"
            v-model:open="dialogOpen"
            :slug="workspace.slug"
            :circle="editing"
            :committees="options.committees"
        />

        <ConfirmDialog
            v-model:open="confirmDelete"
            :title="$t('circles.deleteTitle')"
            :description="
                $t('circles.deleteDescription', { name: toDelete?.name ?? '' })
            "
            :confirm-label="$t('common.delete')"
            @confirm="deleteCircle"
        />
    </div>
</template>

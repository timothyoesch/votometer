<script setup lang="ts">
import { Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import LabelBadge from '@/components/LabelBadge.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/composables/useFormat';
import { show as committeeAgreement } from '@/routes/committee-agreement';
import { edit as security } from '@/routes/security';
import { show } from '@/routes/workspaces';
import {
    create,
    index as affairs,
    show as showAffair,
} from '@/routes/workspaces/affairs';
import type { AffairListItem, VoteItem } from '@/types';

const props = defineProps<{
    workspace: {
        name: string;
        slug: string;
        membersCount: number;
        roleLabel: string;
    };
    upcomingVotes: (VoteItem & {
        affairId: string;
        affairTitle: string;
        affairShortNumber: string | null;
    })[];
    recentAffairs: AffairListItem[];
    /** A Kreis member who lacks the Vereinbarung or 2FA (D-102). */
    committeeAccess: { agreement: boolean; twoFactor: boolean } | null;
    affairsCount: number;
    can: { createAffairs: boolean };
}>();

setLayoutProps({
    breadcrumbs: [
        { title: props.workspace.name, href: show(props.workspace.slug) },
    ],
});
</script>

<template>
    <Head :title="workspace.name" />

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-8 p-4 md:p-6">
        <div>
            <Heading :title="workspace.name" />
            <p class="-mt-6 text-sm text-muted-foreground">
                {{
                    $t('workspaces.show.yourRole', {
                        role: workspace.roleLabel,
                    })
                }}
                ·
                {{
                    $t(
                        'workspaces.show.membersCount',
                        { count: workspace.membersCount },
                        workspace.membersCount,
                    )
                }}
            </p>
        </div>

        <section
            v-if="committeeAccess"
            class="space-y-3 rounded-lg border border-amber-300 p-4 dark:border-amber-800"
            data-test="committee-access"
        >
            <div class="space-y-1">
                <h2 class="font-medium">
                    {{ $t('workspaces.committeeAccess.title') }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    {{ $t('workspaces.committeeAccess.description') }}
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button v-if="!committeeAccess.agreement" size="sm" as-child>
                    <Link :href="committeeAgreement()">{{
                        $t('workspaces.committeeAccess.agreement')
                    }}</Link>
                </Button>
                <Button
                    v-if="!committeeAccess.twoFactor"
                    size="sm"
                    variant="secondary"
                    as-child
                >
                    <Link :href="security()">{{
                        $t('workspaces.committeeAccess.twoFactor')
                    }}</Link>
                </Button>
            </div>
        </section>

        <div
            v-if="affairsCount === 0"
            class="flex flex-col items-start gap-4 rounded-xl border border-dashed p-8"
            data-test="no-affairs"
        >
            <div class="space-y-1">
                <h2 class="font-medium">
                    {{ $t('workspaces.show.emptyTitle') }}
                </h2>
                <p class="max-w-prose text-sm text-muted-foreground">
                    {{ $t('workspaces.show.emptyText') }}
                </p>
            </div>
            <Button v-if="can.createAffairs" as-child>
                <Link :href="create(workspace.slug)"
                    ><Plus class="size-4" />{{ $t('affairs.index.new') }}</Link
                >
            </Button>
        </div>

        <template v-else>
            <section class="space-y-3">
                <Heading
                    variant="small"
                    :title="$t('workspaces.show.upcomingVotes')"
                />
                <p
                    v-if="upcomingVotes.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    {{ $t('workspaces.show.noUpcomingVotes') }}
                </p>
                <ul v-else class="divide-y rounded-lg border">
                    <li v-for="vote in upcomingVotes" :key="vote.id">
                        <Link
                            :href="
                                showAffair({
                                    workspace: workspace.slug,
                                    affair: vote.affairId,
                                })
                            "
                            class="flex flex-wrap items-center gap-x-3 gap-y-1 p-3 text-sm hover:bg-muted/50"
                        >
                            <span class="w-24 shrink-0 font-medium">{{
                                formatDate(vote.plannedDate ?? '')
                            }}</span>
                            <Badge>{{ vote.council }}</Badge>
                            <span class="font-medium">{{ vote.title }}</span>
                            <span
                                class="min-w-0 flex-1 truncate text-muted-foreground"
                            >
                                <span
                                    v-if="vote.affairShortNumber"
                                    class="font-mono"
                                    >{{ vote.affairShortNumber }}</span
                                >
                                {{ vote.affairTitle }}
                            </span>
                        </Link>
                    </li>
                </ul>
            </section>

            <section class="space-y-3">
                <div class="flex items-center justify-between">
                    <Heading
                        variant="small"
                        :title="$t('workspaces.show.recentAffairs')"
                    />
                    <Link
                        :href="affairs(workspace.slug)"
                        class="text-sm underline-offset-4 hover:underline"
                    >
                        {{
                            $t('workspaces.show.allAffairs', {
                                count: affairsCount,
                            })
                        }}
                    </Link>
                </div>
                <ul class="divide-y rounded-lg border">
                    <li v-for="affair in recentAffairs" :key="affair.id">
                        <Link
                            :href="
                                showAffair({
                                    workspace: workspace.slug,
                                    affair: affair.id,
                                })
                            "
                            class="flex flex-col gap-1 p-3 text-sm hover:bg-muted/50"
                        >
                            <span>
                                <span
                                    v-if="affair.shortNumber"
                                    class="mr-2 font-mono text-muted-foreground"
                                    >{{ affair.shortNumber }}</span
                                >
                                <span class="font-medium">{{
                                    affair.title
                                }}</span>
                            </span>
                            <span
                                class="flex flex-wrap gap-2 text-xs text-muted-foreground"
                            >
                                <span v-if="affair.status">{{
                                    affair.status
                                }}</span>
                                <LabelBadge
                                    v-for="label in affair.labels"
                                    :key="label.id"
                                    :label="label"
                                />
                            </span>
                        </Link>
                    </li>
                </ul>
            </section>
        </template>
    </div>
</template>

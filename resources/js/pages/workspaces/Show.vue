<script setup lang="ts">
import { Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { Vote } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { t } from '@/i18n';
import { show } from '@/routes/workspaces';
import { index as members } from '@/routes/workspaces/members';

const props = defineProps<{
    workspace: {
        name: string;
        slug: string;
        membersCount: number;
        roleLabel: string;
    };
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

        <div
            class="flex flex-col items-start gap-4 rounded-xl border border-dashed p-8"
        >
            <Vote class="size-8 text-muted-foreground" aria-hidden="true" />
            <div class="space-y-1">
                <h2 class="font-medium">
                    {{ $t('workspaces.show.placeholderTitle') }}
                </h2>
                <p class="max-w-prose text-sm text-muted-foreground">
                    {{ $t('workspaces.show.placeholderText') }}
                </p>
            </div>
            <Button variant="outline" as-child>
                <Link :href="members(workspace.slug)">
                    {{ $t('workspaces.show.manageMembers') }}
                </Link>
            </Button>
        </div>
    </div>
</template>

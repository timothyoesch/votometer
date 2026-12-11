<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { ArrowRight } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/i18n';
import { index, show, store } from '@/routes/workspaces';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: t('workspaces.index.pageTitle'), href: index() },
        ],
    },
});

defineProps<{
    workspaces: {
        id: string;
        name: string;
        slug: string;
        role: string;
        roleLabel: string;
        membersCount: number;
    }[];
    canCreate: boolean;
}>();
</script>

<template>
    <Head :title="$t('workspaces.index.pageTitle')" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-10 p-4 md:p-6">
        <section>
            <Heading
                :title="$t('workspaces.index.heading')"
                :description="$t('workspaces.index.description')"
            />

            <p
                v-if="workspaces.length === 0"
                class="rounded-lg border border-dashed p-6 text-sm text-muted-foreground"
                data-test="no-workspaces"
            >
                {{ $t('workspaces.index.empty') }}
            </p>

            <ul v-else class="divide-y rounded-lg border">
                <li v-for="workspace in workspaces" :key="workspace.id">
                    <Link
                        :href="show(workspace.slug)"
                        class="flex items-center gap-4 p-4 transition-colors hover:bg-muted/50"
                    >
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-medium">
                                {{ workspace.name }}
                            </p>
                            <p class="text-sm text-muted-foreground">
                                {{
                                    $t(
                                        'workspaces.index.membersCount',
                                        { count: workspace.membersCount },
                                        workspace.membersCount,
                                    )
                                }}
                            </p>
                        </div>
                        <Badge variant="secondary">{{
                            workspace.roleLabel
                        }}</Badge>
                        <ArrowRight
                            class="size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <span class="sr-only">{{
                            $t('workspaces.index.open')
                        }}</span>
                    </Link>
                </li>
            </ul>
        </section>

        <section v-if="canCreate" class="space-y-6">
            <Heading
                variant="small"
                :title="$t('workspaces.create.heading')"
                :description="$t('workspaces.create.description')"
            />

            <Form
                v-bind="store.form()"
                class="flex flex-col gap-4 sm:flex-row sm:items-start"
                v-slot="{ errors, processing }"
            >
                <div class="grid flex-1 gap-2">
                    <Label for="name" class="sr-only">{{
                        $t('fields.name')
                    }}</Label>
                    <Input
                        id="name"
                        name="name"
                        required
                        maxlength="100"
                        :placeholder="$t('workspaces.create.placeholder')"
                    />
                    <InputError :message="errors.name" />
                </div>
                <Button
                    type="submit"
                    :disabled="processing"
                    data-test="create-workspace"
                >
                    {{ $t('workspaces.create.submit') }}
                </Button>
            </Form>
        </section>
    </div>
</template>

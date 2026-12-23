<script setup lang="ts">
import { Head, router, setLayoutProps, usePage } from '@inertiajs/vue3';
import { RotateCcw, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDate, formatDateTime } from '@/composables/useFormat';
import { t } from '@/i18n';
import { destroy, index, restore } from '@/routes/workspaces/trash';

type Item = {
    key: string;
    type: 'affair' | 'vote' | 'scenario' | 'result';
    title: string;
    context: string | null;
    deletedAt: string;
    deletedBy: string | null;
    purgeOn: string;
};

/** The trash (D-111): restore, or as owner delete for good. */
defineProps<{ items: Item[]; days: number; canPurge: boolean }>();

const page = usePage();
const slug = computed(() => page.props.currentWorkspace?.slug ?? '');
setLayoutProps({
    breadcrumbs: [{ title: t('nav.trash'), href: index(slug.value) }],
});

const purging = ref<Item | null>(null);
const params = (item: Item) => ({ workspace: slug.value, item: item.key });
const restoreItem = (item: Item) =>
    router.post(restore(params(item)).url, {}, { preserveScroll: true });
const purge = () => {
    if (!purging.value) return;
    router.delete(destroy(params(purging.value)).url, { preserveScroll: true });
    purging.value = null;
};
</script>

<template>
    <Head :title="t('nav.trash')" />

    <div class="mx-auto flex w-full max-w-4xl flex-col gap-4 p-4 md:p-6">
        <Heading
            :title="$t('nav.trash')"
            :description="$t('trash.help', { days })"
        />

        <p v-if="items.length === 0" class="text-sm text-muted-foreground">
            {{ $t('trash.empty') }}
        </p>
        <ul v-else class="divide-y rounded-lg border text-sm">
            <li
                v-for="item in items"
                :key="item.key"
                class="flex flex-wrap items-center gap-3 p-3"
                data-test="trash-item"
            >
                <Badge variant="outline">{{
                    $t(`trash.types.${item.type}`)
                }}</Badge>
                <div class="min-w-0 flex-1">
                    <p class="font-medium">{{ item.title }}</p>
                    <p
                        v-if="item.context"
                        class="text-xs text-muted-foreground"
                    >
                        {{ item.context }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{
                            $t('trash.deleted', {
                                date: formatDateTime(item.deletedAt),
                                name: item.deletedBy ?? $t('trash.someone'),
                            })
                        }}
                        ·
                        {{
                            $t('trash.purgeOn', {
                                date: formatDate(item.purgeOn),
                            })
                        }}
                    </p>
                </div>
                <Button
                    size="sm"
                    variant="outline"
                    data-test="restore"
                    @click="restoreItem(item)"
                >
                    <RotateCcw class="size-4" />{{ $t('trash.restore') }}
                </Button>
                <Button
                    v-if="canPurge"
                    size="sm"
                    variant="ghost"
                    data-test="purge"
                    @click="purging = item"
                >
                    <Trash2 class="size-4" />{{ $t('trash.purge') }}
                </Button>
            </li>
        </ul>

        <ConfirmDialog
            :open="purging !== null"
            :title="$t('trash.purgeTitle')"
            :description="
                $t('trash.purgeDescription', { title: purging?.title ?? '' })
            "
            :confirm-label="$t('trash.purge')"
            @update:open="(open) => !open && (purging = null)"
            @confirm="purge"
        />
    </div>
</template>

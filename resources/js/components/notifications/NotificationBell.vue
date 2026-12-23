<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { useEchoNotification } from '@laravel/echo-vue';
import { Bell } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { formatDateTime } from '@/composables/useFormat';
import { getJson, postJson } from '@/lib/http';
import {
    index as notificationsIndex,
    read as readRoute,
    readAll as readAllRoute,
} from '@/routes/notifications';
import type { BellItem } from '@/types';

/**
 * The bell (D-107): mentions and replies, newest first. Reverb only says
 * that something arrived; the list comes from the server when opened.
 */
const props = defineProps<{ userId: number; unread: number }>();

const page = usePage();
const unread = ref(props.unread);
watch(
    () => props.unread,
    (value) => (unread.value = value),
);
const items = ref<BellItem[] | null>(null);
const open = ref(false);
const loading = ref(false);

const load = async () => {
    loading.value = true;
    try {
        const data = await getJson<{ unread: number; items: BellItem[] }>(
            notificationsIndex().url,
        );
        items.value = data.items;
        unread.value = data.unread;
    } finally {
        loading.value = false;
    }
};
watch(open, (isOpen) => {
    if (isOpen) void load();
});

useEchoNotification(`App.Models.User.${props.userId}`, () => {
    unread.value++;
    if (open.value) void load();
});

const visit = async (item: BellItem) => {
    if (!item.read) {
        const data = await postJson<{ unread: number }>(
            readRoute(item.id).url,
            {},
        );
        unread.value = data.unread;
        item.read = true;
    }
    open.value = false;
    if (item.url) router.visit(item.url);
};
const readAll = async () => {
    await postJson(readAllRoute().url, {});
    unread.value = 0;
    items.value?.forEach((item) => (item.read = true));
};

const label = computed(() =>
    unread.value > 0
        ? `${page.props.name ?? ''} ${unread.value}`.trim()
        : undefined,
);
</script>

<template>
    <Popover v-model:open="open">
        <PopoverTrigger as-child>
            <Button
                variant="ghost"
                size="icon"
                class="relative"
                :aria-label="
                    $t('notifications.bell', { count: unread }, unread)
                "
                :title="label"
                data-test="bell"
            >
                <Bell class="size-5" />
                <span
                    v-if="unread > 0"
                    class="absolute top-1 right-1 min-w-4 rounded-full bg-rose-600 px-1 text-[10px] leading-4 font-medium text-white tabular-nums"
                    data-test="bell-unread"
                    >{{ unread > 99 ? '99+' : unread }}</span
                >
            </Button>
        </PopoverTrigger>
        <PopoverContent align="end" class="w-96 p-0">
            <header class="flex items-center justify-between border-b p-3">
                <h2 class="text-sm font-medium">
                    {{ $t('notifications.bellTitle') }}
                </h2>
                <Button
                    v-if="unread > 0"
                    variant="ghost"
                    size="sm"
                    data-test="read-all"
                    @click="readAll"
                    >{{ $t('notifications.readAll') }}</Button
                >
            </header>
            <p
                v-if="items !== null && items.length === 0"
                class="p-4 text-sm text-muted-foreground"
            >
                {{ $t('notifications.empty') }}
            </p>
            <p
                v-else-if="items === null"
                class="p-4 text-sm text-muted-foreground"
            >
                {{ $t('common.loading') }}
            </p>
            <ul v-else class="max-h-96 divide-y overflow-y-auto">
                <li v-for="item in items" :key="item.id">
                    <button
                        type="button"
                        class="flex w-full flex-col gap-0.5 p-3 text-left text-sm hover:bg-muted"
                        :class="{ 'bg-sky-50 dark:bg-sky-950/40': !item.read }"
                        data-test="bell-item"
                        @click="visit(item)"
                    >
                        <span class="font-medium">{{
                            $t(
                                `notifications.kinds.${item.kind ?? 'mention'}`,
                                {
                                    name: item.author ?? '?',
                                },
                            )
                        }}</span>
                        <span
                            v-if="item.where"
                            class="text-xs text-muted-foreground"
                            >{{ item.where }}</span
                        >
                        <span v-if="item.excerpt" class="line-clamp-2">{{
                            item.excerpt
                        }}</span>
                        <span
                            v-else-if="item.gone"
                            class="text-xs text-muted-foreground italic"
                            >{{ $t('notifications.gone') }}</span
                        >
                        <span class="text-xs text-muted-foreground"
                            >{{ item.workspace }}
                            <template v-if="item.at"
                                >· {{ formatDateTime(item.at) }}</template
                            ></span
                        >
                    </button>
                </li>
            </ul>
        </PopoverContent>
    </Popover>
</template>

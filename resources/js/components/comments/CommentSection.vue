<script setup lang="ts">
import { MessageSquarePlus } from '@lucide/vue';
import { nextTick, ref } from 'vue';
import CommentComposer from '@/components/comments/CommentComposer.vue';
import CommentThread from '@/components/comments/CommentThread.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import type { SearchableOption } from '@/lib/search';
import type { CommentItem, Mentionable } from '@/types';

/**
 * Feed first, form on demand (D-062): the composer opens above the feed
 * (newest first) when someone clicks «Kommentar schreiben», and closes again
 * after sending or cancelling.
 */
const props = withDefaults(
    defineProps<{
        title?: string;
        description?: string;
        /** Number shown next to the title; defaults to the comments shown. */
        count?: number;
        comments: CommentItem[];
        workspace: string;
        affairId: string | null;
        subject: {
            type: 'affair' | 'vote' | 'scenario' | 'person';
            id: string;
        };
        mentionable: Mentionable[];
        canComment: boolean;
        placeholder?: string;
        addLabel?: string;
        emptyText?: string;
        allowContactLog?: boolean;
        channels?: Record<string, string>;
        resultingVote?: { id: string; label: string } | null;
        stances?: Record<string, string>;
        /** «Betrifft Ratsmitglied» (D-098). */
        people?: SearchableOption[];
        resultingVotes?: { id: string; label: string }[];
        showSubject?: boolean;
        showAffair?: boolean;
        reloadOnly?: string[];
        /** Smaller heading, for dialogs and side panels. */
        compact?: boolean;
    }>(),
    { resultingVote: null },
);

const open = ref(false);
const composer = ref<InstanceType<typeof CommentComposer> | null>(null);
const anchor = ref<HTMLElement | null>(null);
const confirmDiscard = ref(false);

const show = async () => {
    open.value = true;
    await nextTick();
    anchor.value?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
};

const close = () => {
    open.value = false;
    confirmDiscard.value = false;
};

const cancel = () => {
    if (composer.value?.isEmpty() ?? true) close();
    else confirmDiscard.value = true;
};

defineExpose({ open: show, close });
</script>

<template>
    <section class="space-y-3" data-test="comment-section">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0 space-y-0.5">
                <component
                    :is="compact ? 'h3' : 'h2'"
                    :class="compact ? 'text-sm font-medium' : 'font-medium'"
                >
                    {{ title ?? $t('comments.heading') }}
                    <span class="text-muted-foreground tabular-nums"
                        >({{ count ?? comments.length }})</span
                    >
                </component>
                <p v-if="description" class="text-sm text-muted-foreground">
                    {{ description }}
                </p>
            </div>
            <Button
                v-if="canComment && !open"
                size="sm"
                variant="outline"
                class="shrink-0"
                data-test="open-composer"
                @click="show"
            >
                <MessageSquarePlus class="size-4" />
                {{ addLabel ?? $t('comments.write') }}
            </Button>
        </div>

        <div
            v-if="open"
            ref="anchor"
            class="space-y-3 rounded-lg border bg-muted/30 p-3"
        >
            <slot name="composer-extra" />
            <CommentComposer
                ref="composer"
                :workspace="workspace"
                :affair-id="affairId"
                :subject="subject"
                :mentionable="mentionable"
                :placeholder="placeholder"
                :allow-contact-log="allowContactLog"
                :channels="channels"
                :resulting-vote="resultingVote"
                :stances="stances"
                :people="people"
                :resulting-votes="resultingVotes"
                :reload-only="reloadOnly"
                autofocus
                cancellable
                @done="close"
                @cancel="cancel"
            />
        </div>

        <slot name="filters" />

        <CommentThread
            v-if="comments.length"
            :comments="comments"
            :workspace="workspace"
            :mentionable="mentionable"
            :can-comment="canComment"
            :stances="stances"
            :show-subject="showSubject"
            :show-affair="showAffair"
            :reload-only="reloadOnly"
        />
        <p
            v-else-if="!open"
            class="rounded-lg border border-dashed p-4 text-sm text-muted-foreground"
            data-test="comments-empty"
        >
            {{ emptyText ?? $t('comments.empty') }}
        </p>

        <ConfirmDialog
            v-model:open="confirmDiscard"
            :title="$t('comments.discardTitle')"
            :description="$t('comments.discardDescription')"
            :confirm-label="$t('comments.discard')"
            @confirm="close"
        />
    </section>
</template>

<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { MessageSquare, Phone } from '@lucide/vue';
import { ref } from 'vue';
import CommentComposer from '@/components/comments/CommentComposer.vue';
import RichTextEditor from '@/components/comments/RichTextEditor.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useAffairRoutes } from '@/composables/useAffairRoutes';
import { formatDate, formatDateTime } from '@/composables/useFormat';
import type { CommentItem, Mentionable } from '@/types';

const props = defineProps<{
    comments: CommentItem[];
    workspace: string;
    mentionable: Mentionable[];
    canComment: boolean;
    stances?: Record<string, string>;
    /** Show which affair / subject each comment belongs to. */
    showAffair?: boolean;
    showSubject?: boolean;
    reloadOnly?: string[];
}>();

const routes = useAffairRoutes();
const replyTo = ref<string | null>(null);
const editing = ref<string | null>(null);
const editor = ref<
    | InstanceType<typeof RichTextEditor>[]
    | InstanceType<typeof RichTextEditor>
    | null
>(null);
const toDelete = ref<CommentItem | null>(null);

const saveEdit = (comment: CommentItem) => {
    const instance = Array.isArray(editor.value)
        ? editor.value[0]
        : editor.value;
    const body = instance?.json();
    if (!body || instance?.isEmpty()) return;
    router.patch(
        routes.updateComment({
            workspace: props.workspace,
            comment: comment.id,
        }),
        { body },
        {
            preserveScroll: true,
            only: props.reloadOnly,
            onSuccess: () => (editing.value = null),
        },
    );
};

const remove = () => {
    const comment = toDelete.value;
    toDelete.value = null;
    if (comment)
        router.delete(
            routes.destroyComment({
                workspace: props.workspace,
                comment: comment.id,
            }),
            { preserveScroll: true, only: props.reloadOnly },
        );
};
</script>

<template>
    <p v-if="comments.length === 0" class="text-sm text-muted-foreground">
        {{ $t('comments.empty') }}
    </p>
    <ol v-else class="space-y-4" data-test="comment-list">
        <li
            v-for="thread in comments"
            :key="thread.id"
            class="rounded-lg border p-3"
        >
            <template
                v-for="comment in [thread, ...(thread.replies ?? [])]"
                :key="comment.id"
            >
                <article
                    :id="`comment-${comment.id}`"
                    :class="{
                        'mt-3 ml-4 border-l pl-3': comment.id !== thread.id,
                    }"
                >
                    <header
                        class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground"
                    >
                        <component
                            :is="
                                comment.kind === 'contact_log'
                                    ? Phone
                                    : MessageSquare
                            "
                            class="size-3.5"
                            aria-hidden="true"
                        />
                        <span class="font-medium text-foreground">{{
                            comment.author
                        }}</span>
                        <span>{{
                            comment.createdAt
                                ? formatDateTime(comment.createdAt)
                                : ''
                        }}</span>
                        <span v-if="comment.editedAt"
                            >({{ $t('comments.edited') }})</span
                        >
                        <Badge
                            v-if="comment.kind === 'contact_log'"
                            variant="secondary"
                            >{{ $t('comments.kinds.contact_log') }}</Badge
                        >
                        <Badge
                            v-if="
                                showSubject &&
                                comment.id === thread.id &&
                                comment.subject.type !== 'affair' &&
                                comment.subject.label
                            "
                            variant="outline"
                        >
                            {{ comment.subject.label }}
                        </Badge>
                        <template v-if="showAffair && comment.id === thread.id">
                            <span v-if="comment.affair"
                                >· {{ comment.affair.shortNumber ?? '' }}
                                {{ comment.affair.title }}</span
                            >
                            <Badge v-else variant="outline">{{
                                $t('comments.general')
                            }}</Badge>
                        </template>
                    </header>

                    <p
                        v-if="comment.contact"
                        class="mt-1 text-xs text-muted-foreground"
                    >
                        {{
                            [
                                comment.contact.date
                                    ? formatDate(comment.contact.date)
                                    : null,
                                comment.contact.channel,
                            ]
                                .filter(Boolean)
                                .join(' · ')
                        }}
                        <template v-if="comment.contact.stance">
                            ·
                            {{
                                $t('comments.resultedIn', {
                                    stance:
                                        stances?.[comment.contact.stance] ??
                                        $t(
                                            `tally.stances.${comment.contact.stance}`,
                                        ),
                                    vote: comment.contact.vote ?? '',
                                })
                            }}
                        </template>
                    </p>

                    <p
                        v-if="comment.deleted"
                        class="mt-1 text-sm text-muted-foreground italic"
                    >
                        {{ $t('comments.deleted') }}
                    </p>
                    <div
                        v-else-if="editing === comment.id"
                        class="mt-2 space-y-2"
                    >
                        <RichTextEditor
                            ref="editor"
                            :mentionable="mentionable"
                            :initial="comment.json"
                            @submit="saveEdit(comment)"
                        />
                        <div class="flex gap-2">
                            <Button size="sm" @click="saveEdit(comment)">{{
                                $t('common.save')
                            }}</Button>
                            <Button
                                size="sm"
                                variant="ghost"
                                @click="editing = null"
                                >{{ $t('common.cancel') }}</Button
                            >
                        </div>
                    </div>
                    <!-- HTML rendered by the server from a whitelist (D-055). -->
                    <div
                        v-else
                        class="comment-body mt-1"
                        v-html="comment.html"
                    />

                    <div
                        v-if="!comment.deleted && editing !== comment.id"
                        class="mt-1 flex gap-3 text-xs text-muted-foreground"
                    >
                        <button
                            v-if="canComment && comment.id === thread.id"
                            type="button"
                            class="hover:text-foreground"
                            @click="
                                replyTo =
                                    replyTo === thread.id ? null : thread.id
                            "
                        >
                            {{ $t('comments.reply') }}
                        </button>
                        <button
                            v-if="comment.canEdit"
                            type="button"
                            class="hover:text-foreground"
                            @click="editing = comment.id"
                        >
                            {{ $t('common.edit') }}
                        </button>
                        <button
                            v-if="comment.canDelete"
                            type="button"
                            class="hover:text-destructive"
                            @click="toDelete = comment"
                        >
                            {{ $t('common.delete') }}
                        </button>
                    </div>
                </article>
            </template>

            <div v-if="replyTo === thread.id" class="mt-3 ml-4">
                <CommentComposer
                    :workspace="workspace"
                    :affair-id="thread.affair?.id ?? null"
                    :subject="thread.subject"
                    :parent-id="thread.id"
                    :mentionable="mentionable"
                    :reload-only="reloadOnly"
                    @done="replyTo = null"
                />
            </div>
        </li>
    </ol>

    <ConfirmDialog
        :open="toDelete !== null"
        :title="$t('comments.deleteTitle')"
        :description="$t('comments.deleteDescription')"
        :confirm-label="$t('common.delete')"
        @update:open="(open) => !open && (toDelete = null)"
        @confirm="remove"
    />
</template>

<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import RichTextEditor from '@/components/comments/RichTextEditor.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAffairRoutes } from '@/composables/useAffairRoutes';
import { useCommentContext } from '@/composables/useCommentContext';
import { t } from '@/i18n';
import type { SearchableOption } from '@/lib/search';
import { store as storeForPerson } from '@/routes/workspaces/people/comments';
import type { Mentionable } from '@/types';

const props = defineProps<{
    workspace: string;
    /** null: a general note about the person (subject «person», D-058). */
    affairId: string | null;
    subject: { type: 'affair' | 'vote' | 'scenario' | 'person'; id: string };
    mentionable: Mentionable[];
    parentId?: string;
    /** Contact logs are about a member (subject «person»). */
    allowContactLog?: boolean;
    channels?: Record<string, string>;
    /** Resulting stance: written into the main scenario of this vote. */
    resultingVote?: { id: string; label: string } | null;
    stances?: Record<string, string>;
    /**
     * «Betrifft Ratsmitglied» (D-098): with a member chosen, the comment is
     * about them, may be a contact log, and its Haltung may go to one of
     * these votes.
     */
    people?: SearchableOption[];
    resultingVotes?: { id: string; label: string }[];
    reloadOnly?: string[];
    placeholder?: string;
    autofocus?: boolean;
    /** Show «Abbrechen» (the form was opened on demand, D-062). */
    cancellable?: boolean;
}>();
const emit = defineEmits<{ done: []; cancel: [] }>();

const routes = useAffairRoutes();
const context = useCommentContext();
const editor = ref<InstanceType<typeof RichTextEditor> | null>(null);
defineExpose({ isEmpty: () => editor.value?.isEmpty() ?? true });
const today = new Date().toISOString().slice(0, 10);
const state = reactive({
    kind: 'note' as 'note' | 'contact_log',
    contactDate: today,
    channel: 'conversation',
    stance: '',
    person: '',
    voteId: props.resultingVotes?.[0]?.id ?? '',
    processing: false,
    errors: {} as Record<string, string>,
});
// About a member chosen here, or the subject given.
const aboutPerson = computed(
    () => !!props.people && !props.parentId && state.person !== '',
);
const subject = computed(() =>
    aboutPerson.value
        ? { type: 'person' as const, id: state.person }
        : props.subject,
);
const canLogContact = computed(
    () => (props.allowContactLog && !props.parentId) || aboutPerson.value,
);
const isContact = computed(
    () => canLogContact.value && state.kind === 'contact_log',
);
// The vote the resulting Haltung goes to.
const stanceVote = computed(() =>
    aboutPerson.value
        ? (props.resultingVotes?.find((v) => v.id === state.voteId) ?? null)
        : (props.resultingVote ?? null),
);
const personOptions = computed<SearchableOption[]>(() => [
    { value: '', label: t('comments.aboutAffair') },
    ...(props.people ?? []),
]);

const submit = () => {
    const body = editor.value?.json();
    if (!body || editor.value?.isEmpty()) return;

    const url =
        props.affairId === null
            ? storeForPerson({
                  workspace: props.workspace,
                  person: Number(props.subject.id),
              }).url
            : routes.storeComment({
                  workspace: props.workspace,
                  affair: props.affairId,
              });

    router.post(
        url,
        {
            subject_type: subject.value.type,
            subject_id: subject.value.id,
            parent_id: props.parentId ?? null,
            kind: isContact.value ? 'contact_log' : 'note',
            body,
            contact_date: isContact.value ? state.contactDate : null,
            contact_channel: isContact.value ? state.channel : null,
            resulting_stance:
                isContact.value && state.stance && stanceVote.value
                    ? state.stance
                    : null,
            resulting_vote_id:
                isContact.value && state.stance && stanceVote.value
                    ? stanceVote.value.id
                    : null,
            context_vote_id:
                props.affairId === null ? null : (context?.voteId ?? null),
        },
        {
            preserveScroll: true,
            only: props.reloadOnly,
            onStart: () => ((state.processing = true), (state.errors = {})),
            onFinish: () => (state.processing = false),
            onError: (errors) => (state.errors = errors),
            onSuccess: () => {
                editor.value?.clear();
                state.stance = '';
                state.person = '';
                state.kind = 'note';
                emit('done');
            },
        },
    );
};
</script>

<template>
    <form
        class="space-y-2"
        data-test="comment-composer"
        @submit.prevent="submit"
    >
        <p
            v-if="context?.committee"
            class="text-xs text-muted-foreground"
            data-test="committee-reminder"
        >
            {{ $t('comments.committeeReminder') }}
        </p>
        <div v-if="people && !parentId" class="grid gap-1">
            <Label for="comment-person">{{ $t('comments.aboutPerson') }}</Label>
            <SearchableSelect
                id="comment-person"
                v-model="state.person"
                :options="personOptions"
                data-test="comment-person"
            />
        </div>

        <div v-if="canLogContact" class="flex gap-4 text-sm">
            <label class="flex items-center gap-1.5"
                ><input v-model="state.kind" type="radio" value="note" />
                {{ $t('comments.kinds.note') }}</label
            >
            <label class="flex items-center gap-1.5"
                ><input
                    v-model="state.kind"
                    type="radio"
                    value="contact_log"
                    data-test="kind-contact"
                />
                {{ $t('comments.kinds.contact_log') }}</label
            >
        </div>

        <div v-if="isContact" class="grid gap-2 sm:grid-cols-3">
            <div class="grid gap-1">
                <Label for="contact-date">{{
                    $t('comments.contactDate')
                }}</Label>
                <Input
                    id="contact-date"
                    v-model="state.contactDate"
                    type="date"
                    :max="today"
                    required
                />
                <InputError :message="state.errors.contact_date" />
            </div>
            <div class="grid gap-1">
                <Label for="contact-channel">{{
                    $t('comments.channel')
                }}</Label>
                <NativeSelect
                    id="contact-channel"
                    v-model="state.channel"
                    :options="channels ?? {}"
                />
            </div>
            <div
                v-if="
                    stances &&
                    (aboutPerson ? resultingVotes?.length : resultingVote)
                "
                class="grid gap-1"
            >
                <Label for="contact-stance">{{
                    $t('comments.resultingStance')
                }}</Label>
                <NativeSelect
                    id="contact-stance"
                    v-model="state.stance"
                    :options="{ '': $t('comments.noStanceChange'), ...stances }"
                />
                <InputError :message="state.errors.resulting_stance" />
            </div>
            <div
                v-if="aboutPerson && state.stance && resultingVotes?.length"
                class="grid gap-1 sm:col-span-3"
            >
                <Label for="contact-vote">{{
                    $t('comments.resultingVote')
                }}</Label>
                <NativeSelect
                    id="contact-vote"
                    v-model="state.voteId"
                    :options="
                        Object.fromEntries(
                            resultingVotes.map((v) => [v.id, v.label]),
                        )
                    "
                />
                <InputError :message="state.errors.resulting_vote_id" />
            </div>
        </div>

        <RichTextEditor
            ref="editor"
            :mentionable="mentionable"
            :placeholder="placeholder ?? $t('comments.placeholder')"
            :autofocus="autofocus"
            @submit="submit"
        />
        <InputError
            :message="
                state.errors.body ??
                state.errors.kind ??
                state.errors.subject_id
            "
        />

        <div class="flex items-center justify-between gap-2">
            <p class="text-xs text-muted-foreground">
                {{ $t('comments.help') }}
            </p>
            <div class="flex shrink-0 gap-2">
                <Button
                    v-if="cancellable"
                    type="button"
                    size="sm"
                    variant="ghost"
                    data-test="cancel-comment"
                    @click="emit('cancel')"
                >
                    {{ $t('common.cancel') }}
                </Button>
                <Button
                    type="submit"
                    size="sm"
                    :disabled="state.processing"
                    data-test="send-comment"
                >
                    {{ parentId ? $t('comments.reply') : $t('comments.send') }}
                </Button>
            </div>
        </div>
    </form>
</template>

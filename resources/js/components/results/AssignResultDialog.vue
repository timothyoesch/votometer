<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { formatDate } from '@/composables/useFormat';
import { create as createResult } from '@/routes/workspaces/affairs/results';
import { update as linkResult } from '@/routes/workspaces/affairs/votes/result';
import type { ResultItem, VoteItem } from '@/types';

/** Compare the vote with one of the affair's results, or add a new one. */
const props = defineProps<{
    params: { workspace: string; affair: string; vote: string };
    vote: VoteItem;
    results: ResultItem[];
    /** The result it is compared with now. */
    current: string | null;
}>();
const open = defineModel<boolean>('open', { default: false });

const chosenId = ref('');
const error = ref<string | undefined>();
const processing = ref(false);
watch(open, () => {
    chosenId.value = props.current ?? '';
    error.value = undefined;
});

const chosen = computed(() =>
    props.results.find((r) => r.id === chosenId.value),
);
const addHref = computed(() => {
    const { vote, ...affair } = props.params;
    return createResult(affair, { query: { vote } }).url;
});

const submit = () =>
    router.put(
        linkResult(props.params).url,
        { result_id: chosenId.value },
        {
            preserveScroll: true,
            onStart: () => (processing.value = true),
            onFinish: () => (processing.value = false),
            onError: (errors) => (error.value = errors.result_id),
            onSuccess: () => (open.value = false),
        },
    );
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="max-h-[85vh] grid-rows-[auto_minmax(0,1fr)] sm:max-w-2xl"
        >
            <DialogHeader>
                <DialogTitle>{{ $t('results.assign.title') }}</DialogTitle>
                <DialogDescription>{{
                    $t('results.assign.help')
                }}</DialogDescription>
            </DialogHeader>
            <form class="flex min-h-0 flex-col gap-3" @submit.prevent="submit">
                <ul
                    class="min-h-0 flex-1 divide-y overflow-y-auto rounded-lg border text-sm"
                    data-test="assignable-results"
                >
                    <li v-for="r in results" :key="r.id">
                        <label
                            class="flex cursor-pointer items-start gap-3 p-3 hover:bg-muted/50 has-[:checked]:bg-muted/50"
                        >
                            <input
                                v-model="chosenId"
                                type="radio"
                                name="result_id"
                                class="mt-1"
                                :value="r.id"
                            />
                            <span class="min-w-0 flex-1 space-y-0.5">
                                <span class="block font-medium">{{
                                    r.title
                                }}</span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{
                                        [
                                            r.votedAt
                                                ? formatDate(r.votedAt)
                                                : '',
                                            r.reference,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')
                                    }}</span
                                >
                            </span>
                            <span class="shrink-0 tabular-nums"
                                >{{ r.yes }} : {{ r.no }}</span
                            >
                        </label>
                    </li>
                </ul>
                <Link
                    :href="addHref"
                    class="inline-flex items-center gap-1.5 self-start text-sm font-medium underline-offset-4 hover:underline"
                    data-test="add-other-result"
                    ><Plus class="size-4" />{{ $t('results.assign.new') }}</Link
                >
                <p
                    v-if="chosen && chosen.majorityRule !== vote.majorityRule"
                    class="text-xs text-amber-700 dark:text-amber-400"
                    data-test="other-rule"
                >
                    {{
                        $t('results.assign.rule', {
                            rule: vote.majorityRuleLabel,
                        })
                    }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ $t('results.assign.freezes') }}
                </p>
                <InputError :message="error" />
                <DialogFooter>
                    <Button
                        type="submit"
                        :disabled="
                            !chosen || chosen.id === current || processing
                        "
                        data-test="confirm-link"
                    >
                        <Spinner v-if="processing" />
                        {{ $t('results.assign.submit') }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>

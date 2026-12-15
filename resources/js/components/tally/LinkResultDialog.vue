<script setup lang="ts">
import { router } from '@inertiajs/vue3';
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
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { formatDateTime } from '@/composables/useFormat';
import { getJson } from '@/lib/http';
import { update as updateResult } from '@/routes/workspaces/affairs/votes/result';
import { index as resultsIndex } from '@/routes/workspaces/affairs/votes/results';

/** Choose the official vote that belongs to this vote. */
type Candidate = {
    sourceId: string;
    votedAt: string | null;
    billNumber: number | null;
    subject: string | null;
    meaningYes: string | null;
    meaningNo: string | null;
};

const props = defineProps<{
    params: { workspace: string; affair: string; vote: string };
    council: 'NR' | 'SR';
}>();
const open = defineModel<boolean>('open', { default: false });

const candidates = ref<Candidate[] | null>(null);
const loadError = ref<string | null>(null);
const error = ref<string | undefined>();
const chosen = ref('');
const search = ref('');
const processing = ref(false);

watch(open, async (isOpen) => {
    if (!isOpen) return;
    candidates.value = null;
    loadError.value = null;
    error.value = undefined;
    chosen.value = '';
    search.value = '';
    try {
        candidates.value = (
            await getJson<{ candidates: Candidate[] }>(
                resultsIndex(props.params).url,
            )
        ).candidates;
    } catch (e) {
        loadError.value = (e as Error).message;
    }
});

const found = computed(() => {
    const words = search.value.toLowerCase().split(/\s+/).filter(Boolean);
    return (candidates.value ?? []).filter((c) => {
        const text = [
            c.subject,
            c.meaningYes,
            c.meaningNo,
            c.votedAt ? formatDateTime(c.votedAt) : '',
        ]
            .join(' ')
            .toLowerCase();
        return words.every((word) => text.includes(word));
    });
});

// A choice that the search hides must not be linked by accident.
watch(found, (list) => {
    if (!list.some((c) => c.sourceId === chosen.value)) chosen.value = '';
});

const submit = () =>
    router.put(
        updateResult(props.params).url,
        { source_id: chosen.value },
        {
            preserveScroll: true,
            onStart: () => (processing.value = true),
            onFinish: () => (processing.value = false),
            onError: (errors) => (error.value = errors.source_id),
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
                <DialogTitle>{{ $t('results.link.title') }}</DialogTitle>
                <DialogDescription>{{
                    $t('results.link.help')
                }}</DialogDescription>
            </DialogHeader>

            <p v-if="loadError" class="text-sm text-destructive" role="alert">
                {{ loadError }}
            </p>
            <p
                v-else-if="candidates === null"
                class="flex items-center gap-2 text-sm text-muted-foreground"
                role="status"
            >
                <Spinner /> {{ $t('results.link.loading') }}
            </p>
            <p
                v-else-if="candidates.length === 0"
                class="text-sm"
                data-test="no-results"
            >
                {{ $t('results.link.none') }}
                <template v-if="council === 'SR'">{{
                    $t('results.link.srDelay')
                }}</template>
            </p>
            <form
                v-else
                class="flex min-h-0 flex-col gap-3"
                @submit.prevent="submit"
            >
                <Input
                    v-if="candidates.length > 5"
                    v-model="search"
                    type="search"
                    :placeholder="$t('results.link.search')"
                    :aria-label="$t('results.link.search')"
                />
                <p
                    v-if="found.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    {{ $t('results.link.noMatch') }}
                </p>
                <ul
                    class="min-h-0 flex-1 divide-y overflow-y-auto rounded-lg border text-sm"
                    data-test="result-candidates"
                >
                    <li v-for="c in found" :key="c.sourceId">
                        <label
                            class="flex cursor-pointer items-start gap-3 p-3 hover:bg-muted/50"
                        >
                            <input
                                v-model="chosen"
                                type="radio"
                                name="source_id"
                                class="mt-1"
                                :value="c.sourceId"
                            />
                            <span class="min-w-0 space-y-0.5">
                                <span class="block font-medium">{{
                                    c.subject ?? $t('results.link.noSubject')
                                }}</span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                >
                                    <template v-if="c.votedAt">{{
                                        formatDateTime(c.votedAt)
                                    }}</template>
                                    <template v-if="c.billNumber">
                                        ·
                                        {{
                                            $t('results.bill', {
                                                number: c.billNumber,
                                            })
                                        }}</template
                                    >
                                </span>
                                <span v-if="c.meaningYes" class="block text-xs"
                                    >{{ $t('tally.stances.yes') }}:
                                    {{ c.meaningYes }}</span
                                >
                                <span v-if="c.meaningNo" class="block text-xs"
                                    >{{ $t('tally.stances.no') }}:
                                    {{ c.meaningNo }}</span
                                >
                            </span>
                        </label>
                    </li>
                </ul>
                <p
                    v-if="council === 'SR'"
                    class="text-xs text-muted-foreground"
                >
                    {{ $t('results.link.srDelay') }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ $t('results.link.freezes') }}
                </p>
                <InputError :message="error" />
                <DialogFooter>
                    <Button
                        type="submit"
                        :disabled="!chosen || processing"
                        data-test="confirm-link"
                    >
                        <Spinner v-if="processing" />
                        {{ $t('results.link.submit') }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>

<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { onMounted, ref, watch } from 'vue';
import SourceSpinner from '@/components/results/SourceSpinner.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { HttpError, postJson } from '@/lib/http';
import { pastedReference, sourceError } from '@/lib/results';
import { create as createAffair } from '@/routes/workspaces/affairs';
import {
    create as createResult,
    lookup,
} from '@/routes/workspaces/affairs/results';
import type { ResultCandidate } from '@/types';

/**
 * What people copy from the Amtliches Bulletin (D-083). The server reads it;
 * pasting searches at once, typing waits for Enter or the button.
 */
const props = defineProps<{
    /** Without an affair: «Resultat importieren» (D-095), with `lookupUrl`. */
    params: { workspace: string; affair?: string };
    /** Carried over from the page of another affair. */
    initial?: string | null;
    /** Ask here instead of the affair's lookup. */
    lookupUrl?: string;
    /** Sent along, e.g. the affair number typed in. */
    extra?: Record<string, string | null>;
}>();
/** The votes found; empty once the text no longer stands for them. */
const emit = defineEmits<{
    found: [candidates: ResultCandidate[]];
    /** Why nothing was found, e.g. «affair_needed»; null once it's reset. */
    mistake: [reason: string | null];
}>();

type Mistake = {
    message: string;
    reason: string | null;
    /** Where the pasted number belongs. */
    reference: string | null;
    otherNumber: string | null;
    affair: { id: string; shortNumber: string } | null;
};

const text = ref(props.initial ?? '');
const searching = ref(false);
const mistake = ref<Mistake | null>(null);

// Only the answer to the latest question counts.
let current = 0;

const forget = () => {
    current++;
    searching.value = false;
    mistake.value = null;
    emit('found', []);
    emit('mistake', null);
};
watch(text, forget, { flush: 'sync' });

const search = async () => {
    forget();
    const mine = current;
    searching.value = true;
    try {
        const { candidates } = await postJson<{
            candidates: ResultCandidate[];
        }>(
            props.lookupUrl ??
                lookup({
                    workspace: props.params.workspace,
                    affair: props.params.affair ?? '',
                }).url,
            { reference: text.value, ...props.extra },
        );
        if (mine === current) emit('found', candidates);
    } catch (error) {
        if (mine !== current) return;
        const data = (
            error instanceof HttpError ? error.data : {}
        ) as Partial<Mistake>;
        mistake.value = {
            message: sourceError(error),
            reason: data.reason ?? null,
            reference: data.reference ?? null,
            otherNumber: data.otherNumber ?? null,
            affair: data.affair ?? null,
        };
        emit('mistake', mistake.value.reason);
    } finally {
        if (mine === current) searching.value = false;
    }
};

const take = (data: DataTransfer | null) => {
    if (!data) return;
    text.value = pastedReference(data);
    void search();
};

onMounted(() => {
    if (props.initial) void search();
});

defineExpose({ search });
</script>

<template>
    <div class="grid gap-2">
        <Label for="reference">{{ $t('results.create.reference') }}</Label>
        <div class="flex flex-col gap-2 sm:flex-row">
            <Input
                id="reference"
                v-model="text"
                autofocus
                autocomplete="off"
                spellcheck="false"
                :placeholder="$t('results.create.placeholder')"
                :aria-invalid="mistake !== null"
                aria-describedby="reference-help reference-status"
                data-test="reference"
                @paste.prevent="take($event.clipboardData)"
                @drop.prevent="take($event.dataTransfer)"
                @keydown.enter.prevent="search"
            />
            <Button
                type="button"
                variant="outline"
                :disabled="searching"
                data-test="look-up"
                @click="search"
                >{{ $t('common.search') }}</Button
            >
        </div>
        <p id="reference-help" class="text-xs text-muted-foreground">
            {{ $t('results.create.referenceHelp') }}
        </p>
        <div id="reference-status" aria-live="polite">
            <SourceSpinner
                v-if="searching"
                :label="$t('results.create.searching')"
            />
            <div
                v-else-if="mistake"
                class="space-y-2 text-sm"
                data-test="reference-mistake"
            >
                <p class="text-destructive">{{ mistake.message }}</p>
                <Link
                    v-if="mistake.affair"
                    class="font-medium underline underline-offset-4"
                    data-test="go-to-affair"
                    :href="
                        createResult(
                            {
                                workspace: params.workspace,
                                affair: mistake.affair.id,
                            },
                            { query: { reference: mistake.reference } },
                        )
                    "
                    >{{
                        $t('results.create.goTo', {
                            number: mistake.affair.shortNumber,
                        })
                    }}</Link
                >
                <Link
                    v-else-if="mistake.otherNumber"
                    class="font-medium underline underline-offset-4"
                    data-test="import-affair-first"
                    :href="
                        createAffair(params.workspace, {
                            query: {
                                number: mistake.otherNumber,
                                reference: mistake.reference,
                            },
                        })
                    "
                    >{{
                        $t('results.create.import', {
                            number: mistake.otherNumber,
                        })
                    }}</Link
                >
            </div>
        </div>
    </div>
</template>

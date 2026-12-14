<script setup lang="ts">
import { ref, watch } from 'vue';
import NativeSelect from '@/components/NativeSelect.vue';
import TextArea from '@/components/TextArea.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { STANCE_KEYS, stanceStyle } from '@/composables/useStanceStyle';
import { formatDateTime } from '@/composables/useFormat';
import { getJson } from '@/lib/http';
import type { OurPosition, Stance } from '@/lib/tally';
import type {
    AssessmentPatch,
    AssessmentState,
    HistoryEvent,
    Member,
    TallyOptions,
} from '@/types';

const props = defineProps<{
    member: Member | null;
    assessment: AssessmentState | null;
    options: TallyOptions;
    ourPosition: OurPosition;
    canAssess: boolean;
    historyUrl: string;
}>();
const emit = defineEmits<{ save: [patch: AssessmentPatch]; close: [] }>();

const stance = ref<Stance>('unknown');
const confidence = ref('');
const source = ref('');
const note = ref('');

watch(
    () => [props.member, props.assessment] as const,
    () => {
        stance.value = props.assessment?.stance ?? 'unknown';
        confidence.value = props.assessment?.confidence ?? '';
        source.value = props.assessment?.source ?? '';
        note.value = props.assessment?.note ?? '';
    },
    { immediate: true },
);

// History of this member in the scenario (Phase 7), loaded on demand.
const history = ref<HistoryEvent[] | null>(null);
const showHistory = async () => {
    if (!props.member) return;
    history.value = (
        await getJson<{ events: HistoryEvent[] }>(
            `${props.historyUrl}?person=${props.member.id}`,
        )
    ).events;
};
watch(
    () => props.member?.id,
    () => (history.value = null),
);

const save = () => {
    if (!props.member) return;
    emit('save', {
        person_id: props.member.id,
        stance: stance.value,
        confidence: confidence.value || null,
        source: source.value || null,
        note: note.value.trim() || null,
    });
};
</script>

<template>
    <Dialog
        :open="member !== null"
        @update:open="(open) => !open && emit('close')"
    >
        <DialogContent v-if="member" class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle class="flex items-center gap-3">
                    <img
                        v-if="member.portrait"
                        :src="member.portrait"
                        alt=""
                        class="size-12 rounded-full object-cover"
                    />
                    <span>
                        {{ member.name }}
                        <span
                            class="block text-sm font-normal text-muted-foreground"
                        >
                            {{
                                [
                                    member.parlGroup?.abbreviation,
                                    member.party,
                                    member.canton,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')
                            }}
                        </span>
                    </span>
                </DialogTitle>
                <DialogDescription
                    v-if="member.portrait && member.portraitSource"
                    class="text-xs"
                >
                    <a
                        :href="member.portraitSource"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="hover:underline"
                        >{{ $t('tally.portraitCredit') }}</a
                    >
                </DialogDescription>
            </DialogHeader>

            <form class="space-y-4" @submit.prevent="save">
                <fieldset class="grid gap-2" :disabled="!canAssess">
                    <legend class="mb-1 text-sm font-medium">
                        {{ $t('tally.dialog.stance') }}
                    </legend>
                    <div class="flex flex-wrap gap-2">
                        <label
                            v-for="(key, i) in STANCE_KEYS"
                            :key="key"
                            class="cursor-pointer"
                        >
                            <input
                                v-model="stance"
                                type="radio"
                                :value="key"
                                class="peer sr-only"
                            />
                            <span
                                class="inline-flex rounded-full px-3 py-1 text-sm ring-offset-2 peer-checked:ring-2 peer-checked:ring-ring peer-focus-visible:ring-2"
                                :class="stanceStyle(key, ourPosition).chip"
                            >
                                <span class="mr-1 text-xs opacity-60">{{
                                    i + 1
                                }}</span
                                >{{ options.stances[key] }}
                            </span>
                        </label>
                    </div>
                </fieldset>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-1">
                        <Label for="confidence">{{
                            $t('tally.dialog.confidence')
                        }}</Label>
                        <NativeSelect
                            id="confidence"
                            v-model="confidence"
                            :options="{ '': '–', ...options.confidence }"
                            :disabled="!canAssess"
                        />
                    </div>
                    <div class="grid gap-1">
                        <Label for="source">{{
                            $t('tally.dialog.source')
                        }}</Label>
                        <NativeSelect
                            id="source"
                            v-model="source"
                            :options="{ '': '–', ...options.sources }"
                            :disabled="!canAssess"
                        />
                    </div>
                </div>

                <div class="grid gap-1">
                    <Label for="note">{{ $t('tally.dialog.note') }}</Label>
                    <TextArea
                        id="note"
                        v-model="note"
                        rows="3"
                        maxlength="2000"
                        :disabled="!canAssess"
                    />
                </div>

                <p class="text-xs text-muted-foreground">
                    <template v-if="assessment?.updated_at">{{
                        $t('tally.dialog.updatedAt', {
                            date: formatDateTime(assessment.updated_at),
                        })
                    }}</template>
                    <button
                        v-if="history === null"
                        type="button"
                        class="ml-2 underline"
                        data-test="show-history"
                        @click="showHistory"
                    >
                        {{ $t('tally.dialog.history') }}
                    </button>
                </p>
                <ol
                    v-if="history"
                    class="max-h-40 space-y-1 overflow-y-auto text-xs text-muted-foreground"
                    data-test="history"
                >
                    <li v-if="history.length === 0">
                        {{ $t('tally.dialog.noHistory') }}
                    </li>
                    <li v-for="event in history" :key="event.id">
                        {{ formatDateTime(event.at) }} · {{ event.by ?? '?' }}:
                        {{ options.stances[event.old] }} →
                        {{ options.stances[event.new] }}
                        <template v-if="event.undo"
                            >({{ $t('tally.undo') }})</template
                        >
                        <template v-if="event.note">
                            · «{{ event.note }}»</template
                        >
                    </li>
                </ol>

                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="secondary"
                        @click="emit('close')"
                        >{{ $t('common.close') }}</Button
                    >
                    <Button
                        v-if="canAssess"
                        type="submit"
                        data-test="save-assessment"
                        >{{ $t('common.save') }}</Button
                    >
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>

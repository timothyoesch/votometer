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
import type { OurPosition, Stance } from '@/lib/tally';
import type {
    AssessmentPatch,
    AssessmentState,
    Member,
    TallyOptions,
} from '@/types';

const props = defineProps<{
    member: Member | null;
    assessment: AssessmentState | null;
    options: TallyOptions;
    ourPosition: OurPosition;
    canAssess: boolean;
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

                <p
                    v-if="assessment?.updated_at"
                    class="text-xs text-muted-foreground"
                >
                    {{
                        $t('tally.dialog.updatedAt', {
                            date: formatDateTime(assessment.updated_at),
                        })
                    }}
                </p>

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

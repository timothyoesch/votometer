<script setup lang="ts">
import { Check, Pipette } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Input } from '@/components/ui/input';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { t } from '@/i18n';

/**
 * Label colour: a palette by default (Label::PALETTE), a free colour only on
 * request. Emits `update:modelValue` when a colour is chosen.
 */
const props = defineProps<{
    modelValue: string;
    palette: string[];
    id?: string;
}>();
const emit = defineEmits<{ 'update:modelValue': [color: string] }>();

const open = ref(false);
const current = computed(() => props.modelValue.toUpperCase());
const inPalette = computed(() =>
    props.palette.some((color) => color.toUpperCase() === current.value),
);
// A colour outside the palette shows the custom field straight away.
const custom = ref(!inPalette.value);
const hex = ref(current.value);
watch(current, (value) => (hex.value = value));
watch(open, (isOpen) => {
    if (isOpen) custom.value = !inPalette.value;
});

const colorName = (color: string) => {
    const key = `labels.colors.${color.replace('#', '').toUpperCase()}`;
    const name = t(key);

    return name === key ? color.toUpperCase() : name;
};

const choose = (color: string) => {
    emit('update:modelValue', color.toUpperCase());
    open.value = false;
};

const validHex = (value: string) => /^#[0-9A-Fa-f]{6}$/.test(value);
const applyHex = (event: Event) => {
    const raw = (event.target as HTMLInputElement).value.trim();
    const value = raw.startsWith('#') ? raw : `#${raw}`;
    if (validHex(value)) emit('update:modelValue', value.toUpperCase());
    else hex.value = current.value;
};
</script>

<template>
    <Popover v-model:open="open">
        <PopoverTrigger as-child>
            <button
                :id="id"
                type="button"
                class="size-8 shrink-0 rounded-full border-2 border-background shadow-[0_0_0_1px_var(--color-border)] transition-transform hover:scale-110 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                :style="{ backgroundColor: current }"
                :aria-label="
                    $t('labels.colorPicker.current', {
                        color: colorName(current),
                    })
                "
                :title="$t('labels.colorPicker.choose')"
                data-test="label-color"
            />
        </PopoverTrigger>
        <PopoverContent align="start" class="w-auto space-y-3 p-3">
            <div
                class="grid grid-cols-7 gap-2"
                role="radiogroup"
                :aria-label="$t('labels.colorPicker.palette')"
            >
                <button
                    v-for="color in palette"
                    :key="color"
                    type="button"
                    role="radio"
                    :aria-checked="color.toUpperCase() === current"
                    :aria-label="colorName(color)"
                    :title="colorName(color)"
                    class="flex size-7 items-center justify-center rounded-full text-white transition-transform hover:scale-110 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                    :style="{ backgroundColor: color }"
                    :data-test="`swatch-${color.replace('#', '')}`"
                    @click="choose(color)"
                >
                    <Check
                        v-if="color.toUpperCase() === current"
                        class="size-4"
                    />
                </button>
            </div>

            <button
                v-if="!custom"
                type="button"
                class="flex items-center gap-1.5 text-xs text-muted-foreground hover:text-foreground"
                data-test="custom-color"
                @click="custom = true"
            >
                <Pipette class="size-3.5" />
                {{ $t('labels.colorPicker.custom') }}
            </button>
            <div v-else class="space-y-1.5 border-t pt-3">
                <p class="text-xs font-medium">
                    {{ $t('labels.colorPicker.custom') }}
                </p>
                <div class="flex items-center gap-2">
                    <input
                        type="color"
                        :value="current"
                        :aria-label="$t('labels.colorPicker.custom')"
                        class="h-8 w-10 cursor-pointer rounded border bg-transparent"
                        @change="
                            (e) =>
                                emit(
                                    'update:modelValue',
                                    (
                                        e.target as HTMLInputElement
                                    ).value.toUpperCase(),
                                )
                        "
                    />
                    <Input
                        v-model="hex"
                        class="h-8 w-28 font-mono uppercase"
                        maxlength="7"
                        :aria-label="$t('labels.colorPicker.customHelp')"
                        data-test="custom-hex"
                        @change="applyHex($event)"
                        @keydown.enter.prevent="applyHex($event)"
                    />
                </div>
                <p class="text-xs text-muted-foreground">
                    {{ $t('labels.colorPicker.customHelp') }}
                </p>
            </div>
        </PopoverContent>
    </Popover>
</template>

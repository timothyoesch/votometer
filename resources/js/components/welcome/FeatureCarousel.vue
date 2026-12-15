<script setup lang="ts">
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { useDebounceFn } from '@vueuse/core';
import { ref, useTemplateRef } from 'vue';
import { Button } from '@/components/ui/button';

/**
 * Feature pictures of the landing page. A plain scroll container with snap
 * points: swiping works natively, the buttons only scroll it. It never moves
 * on its own. The pictures show invented data and come from
 * scripts/handbuch/screenshots.mjs (landingpage).
 */
const features = [
    'count',
    'seats',
    'contacts',
    'scenarios',
    'result',
    'guests',
] as const;

const images = import.meta.glob<string>('../../../images/welcome/*.webp', {
    eager: true,
    query: '?url',
    import: 'default',
});
const image = (key: string, device: 'desktop' | 'phone') =>
    images[`../../../images/welcome/${key}-${device}.webp`];

const track = useTemplateRef<HTMLElement>('track');
const active = ref(0);

const go = (index: number) => {
    active.value = index;
    track.value?.scrollTo({
        left: index * track.value.clientWidth,
        behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches
            ? 'auto'
            : 'smooth',
    });
};

// Once scrolling has stopped, so that the buttons don't flicker on the way.
const onScroll = useDebounceFn(() => {
    if (track.value?.clientWidth) {
        active.value = Math.round(
            track.value.scrollLeft / track.value.clientWidth,
        );
    }
}, 80);
</script>

<template>
    <div role="group" :aria-label="$t('welcome.features.title')">
        <div class="mb-6 hidden flex-wrap gap-2 sm:flex">
            <button
                v-for="(key, i) in features"
                :key="key"
                type="button"
                class="rounded-full border px-4 py-1.5 text-sm font-medium transition-colors"
                :class="
                    i === active
                        ? 'border-primary bg-primary text-primary-foreground'
                        : 'bg-background text-muted-foreground hover:text-foreground'
                "
                :aria-current="i === active"
                :data-test="`feature-${key}`"
                @click="go(i)"
            >
                {{ $t(`welcome.features.${key}.tab`) }}
            </button>
        </div>

        <div
            ref="track"
            tabindex="0"
            class="flex snap-x snap-mandatory [scrollbar-width:none] overflow-x-auto rounded-xl focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-ring [&::-webkit-scrollbar]:hidden"
            :aria-label="$t('welcome.features.pictures')"
            role="region"
            data-test="feature-track"
            @scroll.passive="onScroll"
        >
            <figure
                v-for="(key, i) in features"
                :key="key"
                class="w-full shrink-0 snap-center snap-always px-1 pb-2 transition-opacity duration-500 motion-reduce:transition-none"
                :class="i === active ? '' : 'opacity-40'"
            >
                <picture>
                    <source
                        media="(min-width: 640px)"
                        :srcset="image(key, 'desktop')"
                        width="2200"
                        height="1376"
                    />
                    <img
                        :src="image(key, 'phone')"
                        :alt="$t(`welcome.features.${key}.alt`)"
                        width="780"
                        height="1240"
                        loading="lazy"
                        decoding="async"
                        class="mx-auto h-auto w-full max-w-80 rounded-xl border bg-muted shadow-md sm:max-w-none"
                    />
                </picture>
                <figcaption class="mx-auto mt-5 max-w-2xl text-center">
                    <h3 class="font-medium">
                        {{ $t(`welcome.features.${key}.title`) }}
                    </h3>
                    <p class="mt-1 text-muted-foreground">
                        {{ $t(`welcome.features.${key}.text`) }}
                    </p>
                </figcaption>
            </figure>
        </div>

        <div class="mt-5 flex items-center justify-center gap-4">
            <Button
                variant="outline"
                size="icon"
                :disabled="active === 0"
                :aria-label="$t('welcome.features.previous')"
                data-test="feature-previous"
                @click="go(active - 1)"
                ><ChevronLeft class="size-4"
            /></Button>
            <span class="text-sm text-muted-foreground tabular-nums"
                >{{ active + 1 }} / {{ features.length }}</span
            >
            <Button
                variant="outline"
                size="icon"
                :disabled="active === features.length - 1"
                :aria-label="$t('welcome.features.next')"
                data-test="feature-next"
                @click="go(active + 1)"
                ><ChevronRight class="size-4"
            /></Button>
        </div>
    </div>
</template>

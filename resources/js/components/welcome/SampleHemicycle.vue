<script setup lang="ts">
import { computed } from 'vue';

/**
 * Decorative example for the landing page: a 200-seat chamber, coloured
 * from left (for us) to right (against us). Not real data.
 */
const ROWS = 8;
const INNER = 36;
const STEP = 8.5;

const COLOURS = {
    yes: '#059669',
    leanYes: '#a7f3d0',
    open: 'transparent',
    abstain: '#fde68a',
    leanNo: '#fecdd3',
    no: '#e11d48',
} as const;

// Seats per colour, from left to right; adds up to 200.
const SPLIT: [keyof typeof COLOURS, number][] = [
    ['yes', 74],
    ['leanYes', 22],
    ['open', 21],
    ['abstain', 4],
    ['leanNo', 17],
    ['no', 62],
];

const seats = computed(() => {
    const radii = Array.from({ length: ROWS }, (_, i) => INNER + i * STEP);
    const total = radii.reduce((sum, r) => sum + r, 0);
    const perRow = radii.map((r) => Math.round((200 * r) / total));
    perRow[ROWS - 1] += 200 - perRow.reduce((sum, n) => sum + n, 0);

    const all: { x: number; y: number; angle: number }[] = [];
    radii.forEach((r, row) => {
        const n = perRow[row];
        for (let i = 0; i < n; i++) {
            const angle = Math.PI - (Math.PI * i) / (n - 1);
            all.push({
                x: 110 + r * Math.cos(angle),
                y: 104 - r * Math.sin(angle),
                angle,
            });
        }
    });
    all.sort((a, b) => b.angle - a.angle);

    const colours = SPLIT.flatMap(([key, n]) =>
        Array<keyof typeof COLOURS>(n).fill(key),
    );

    return all.map((seat, i) => ({ ...seat, kind: colours[i] }));
});
</script>

<template>
    <svg viewBox="0 0 220 112" aria-hidden="true" class="w-full">
        <circle
            v-for="(seat, i) in seats"
            :key="i"
            class="seat"
            :style="{ animationDelay: `${300 + i * 5}ms` }"
            :cx="seat.x.toFixed(2)"
            :cy="seat.y.toFixed(2)"
            r="3"
            :fill="COLOURS[seat.kind]"
            :stroke="seat.kind === 'open' ? 'currentColor' : 'none'"
            :stroke-opacity="seat.kind === 'open' ? 0.45 : 0"
            stroke-width="0.8"
            stroke-dasharray="1.2 1"
        />
        <circle cx="110" cy="104" r="3.2" class="fill-current" />
    </svg>
</template>

<style scoped>
/* The seats fill up from left to right, once. */
@media (prefers-reduced-motion: no-preference) {
    .seat {
        animation: seat 0.4s ease-out backwards;
        transform-box: fill-box;
        transform-origin: center;
    }
}

@keyframes seat {
    from {
        opacity: 0;
        transform: scale(0);
    }
}
</style>

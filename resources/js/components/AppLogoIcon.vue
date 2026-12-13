<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<!--
    Votometer mark «Mehrheit»: two rows of the Nationalrat hemicycle with the
    presidium as a dot. The left (yes) side is solid and reaches past the
    middle, the right side is faded. Filled shapes only, so `fill-current`
    and `text-*` classes colour it.
-->
<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 24 24"
        :class="className"
        v-bind="$attrs"
    >
        <path
            fill="currentColor"
            d="M1.2 16.5A10.8 10.8 0 0 1 13.69 5.83L13.28 8.4A8.2 8.2 0 0 0 3.8 16.5ZM4.9 16.5A7.1 7.1 0 0 1 13.11 9.49L12.7 12.06A4.5 4.5 0 0 0 7.5 16.5ZM12 14.6a1.9 1.9 0 1 1 0 3.8a1.9 1.9 0 1 1 0-3.8Z"
        />
        <path
            fill="currentColor"
            fill-opacity="0.35"
            d="M14.98 6.12A10.8 10.8 0 0 1 22.8 16.5L20.2 16.5A8.2 8.2 0 0 0 14.26 8.62ZM14.54 9.87A7.1 7.1 0 0 1 19.1 16.5L16.5 16.5A4.5 4.5 0 0 0 13.61 12.3Z"
        />
    </svg>
</template>

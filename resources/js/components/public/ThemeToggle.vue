<script setup lang="ts">
import { Moon, Sun } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { useAppearance } from '@/composables/useAppearance';
import { t } from '@/i18n';

/**
 * Light or dark on the public pages (D-109). Stored like the choice in the
 * settings (browser and cookie), so both stay in step.
 */
const { resolvedAppearance, updateAppearance } = useAppearance();
const dark = computed(() => resolvedAppearance.value === 'dark');
const label = computed(() =>
    dark.value ? t('public.theme.toLight') : t('public.theme.toDark'),
);
</script>

<template>
    <Button
        variant="ghost"
        size="icon"
        :aria-label="label"
        :title="label"
        data-test="theme-toggle"
        @click="updateAppearance(dark ? 'light' : 'dark')"
    >
        <Sun v-if="dark" class="size-5" />
        <Moon v-else class="size-5" />
    </Button>
</template>

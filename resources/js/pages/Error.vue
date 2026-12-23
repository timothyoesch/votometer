<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { Button } from '@/components/ui/button';
import { home } from '@/routes';

// Rendered by the exception handler for 403, 404, 429, 500 and 503 (D-113).
const props = defineProps<{ status: number }>();

const { t } = useI18n();

const known = [403, 404, 429, 500, 503];
const key = computed(() =>
    known.includes(props.status) ? String(props.status) : '500',
);
const title = computed(() => t(`errors.${key.value}.title`));

function back(): void {
    window.history.back();
}
</script>

<template>
    <Head :title="title" />

    <div class="grid gap-6 text-center" data-test="error-page">
        <div class="grid gap-2">
            <p
                class="text-sm font-medium text-muted-foreground tabular-nums"
                data-test="error-code"
            >
                {{ $t('errors.code', { code: status }) }}
            </p>
            <h1 class="text-xl font-medium">{{ title }}</h1>
            <p class="text-sm text-muted-foreground">
                {{ $t(`errors.${key}.description`) }}
            </p>
        </div>
        <div class="flex flex-wrap justify-center gap-2">
            <Button variant="outline" data-test="error-back" @click="back">
                {{ $t('errors.back') }}
            </Button>
            <Button as-child>
                <Link :href="home()" data-test="error-home">{{
                    $t('errors.home')
                }}</Link>
            </Button>
        </div>
    </div>
</template>

<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { t } from '@/i18n';

defineOptions({ layout: { title: t('guests.ended.title'), description: '' } });
</script>

<template>
    <Head :title="$t('guests.ended.title')" />
    <p class="text-center text-sm text-muted-foreground">
        {{ $t('guests.ended.description') }}
    </p>
</template>

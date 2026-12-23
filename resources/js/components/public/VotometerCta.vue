<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { home } from '@/routes';

/** A short word about Votometer on the public pages (D-109). */
</script>

<template>
    <aside
        class="flex flex-wrap items-center justify-between gap-3 rounded-lg border bg-muted/40 p-4 text-sm"
        data-test="cta"
    >
        <p class="max-w-prose">{{ $t('public.cta.text') }}</p>
        <Button variant="outline" size="sm" as-child>
            <Link :href="home()">{{ $t('public.cta.link') }}</Link>
        </Button>
    </aside>
</template>

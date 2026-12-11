<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Button } from '@/components/ui/button';
import { dashboard, login } from '@/routes';

// Placeholder only. The public landing page is built in Phase 8b.
</script>

<template>
    <Head :title="$t('welcome.pageTitle')" />

    <main
        class="flex min-h-svh flex-col items-center justify-center gap-6 bg-background p-6 text-center"
    >
        <AppLogoIcon class="size-12 fill-current text-foreground" />
        <div class="space-y-2">
            <h1 class="text-2xl font-semibold">{{ $page.props.name }}</h1>
            <p class="text-muted-foreground">{{ $t('app.tagline') }}</p>
        </div>
        <Button as-child>
            <Link v-if="$page.props.auth.user" :href="dashboard()">
                {{ $t('welcome.toDashboard') }}
            </Link>
            <Link v-else :href="login()">{{ $t('common.logIn') }}</Link>
        </Button>
    </main>
</template>

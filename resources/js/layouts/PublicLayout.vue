<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import AffairLookup from '@/components/public/AffairLookup.vue';
import ThemeToggle from '@/components/public/ThemeToggle.vue';
import { Button } from '@/components/ui/button';
import { Toaster } from '@/components/ui/sonner';
import { home, login } from '@/routes';
import { index as people } from '@/routes/public/people';

/** Public pages (D-109): official data, for everyone. */
const handbook = '/handbuch/';
// The search page has its own, large field.
const page = usePage();
const onSearch = computed(() => page.component === 'public/Search');
</script>

<template>
    <!-- overflow-x-clip: full-width backgrounds don't cause a horizontal scrollbar. -->
    <div class="min-h-svh overflow-x-clip bg-background text-foreground">
        <header
            class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-3 px-4 py-4 md:px-6"
        >
            <Link :href="home()" class="flex items-center gap-2 font-semibold">
                <AppLogoIcon class="size-7" />
                {{ $page.props.name }}
            </Link>
            <nav class="flex flex-wrap items-center gap-2">
                <AffairLookup v-if="!onSearch" compact />
                <ThemeToggle />
                <Button variant="ghost" as-child>
                    <Link :href="people()" data-test="nav-people">{{
                        $t('public.nav.people')
                    }}</Link>
                </Button>
                <Button variant="outline" as-child>
                    <Link :href="login()">{{ $t('common.logIn') }}</Link>
                </Button>
            </nav>
        </header>

        <main class="mx-auto max-w-5xl px-4 pb-12 md:px-6">
            <slot />
        </main>

        <footer
            class="mx-auto max-w-5xl space-y-1 border-t px-4 py-6 text-xs text-muted-foreground md:px-6"
        >
            <p>{{ $t('public.footer.sources') }}</p>
            <p>
                <a :href="`${handbook}datenschutz`" class="underline">{{
                    $t('public.footer.privacy')
                }}</a>
                ·
                <a :href="handbook" class="underline">{{
                    $t('welcome.handbook')
                }}</a>
            </p>
        </footer>
        <Toaster />
    </div>
</template>

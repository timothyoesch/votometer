<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowRight, Search, Users } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { t } from '@/i18n';
import { home } from '@/routes';
import { lookup } from '@/routes/public';
import { index as people } from '@/routes/public/people';

/**
 * Look up a Geschäft by its number, nothing else (D-109).
 */
const page = usePage();
const number = ref('');
const error = computed(
    () => (page.props.errors as Record<string, string> | undefined)?.nummer,
);
const processing = ref(false);

// A few well-known numbers to try.
const EXAMPLES = ['21.426', '23.041', '26.424'];

const go = (value = number.value) => {
    const nummer = value.trim();
    if (!nummer) return;
    processing.value = true;
    router.get(
        lookup({ query: { nummer } }).url,
        {},
        { onFinish: () => (processing.value = false) },
    );
};
</script>

<template>
    <Head :title="t('public.search.title')" />

    <div class="relative isolate py-10 sm:py-16" data-test="search-page">
        <!-- The two sides of the chamber, as on the landing page: the whole
             window wide, behind the header too. -->
        <div
            class="pointer-events-none absolute -top-28 left-1/2 -z-10 h-[34rem] w-screen -translate-x-1/2 bg-[radial-gradient(45rem_28rem_at_10%_0%,--alpha(var(--color-emerald-500)/14%),transparent),radial-gradient(45rem_28rem_at_95%_10%,--alpha(var(--color-rose-500)/10%),transparent)]"
            aria-hidden="true"
        />

        <div class="mx-auto max-w-2xl space-y-8 text-center">
            <div
                class="animate-in space-y-3 duration-700 fill-mode-both fade-in slide-in-from-bottom-3 motion-reduce:animate-none"
            >
                <p
                    class="text-sm font-medium tracking-wide text-emerald-700 uppercase dark:text-emerald-400"
                >
                    {{ $t('public.search.eyebrow') }}
                </p>
                <h1
                    class="text-3xl font-semibold tracking-tight text-balance sm:text-4xl"
                >
                    {{ $t('public.search.heading') }}
                </h1>
                <p class="text-lg text-balance text-muted-foreground">
                    {{ $t('public.search.lead') }}
                </p>
            </div>

            <form
                role="search"
                class="animate-in delay-100 duration-700 fill-mode-both fade-in slide-in-from-bottom-3 motion-reduce:animate-none"
                data-test="search-form"
                @submit.prevent="go()"
            >
                <label for="search-number" class="sr-only">{{
                    $t('public.lookup.label')
                }}</label>
                <div
                    class="flex items-center gap-2 rounded-2xl border bg-card p-2 shadow-lg ring-emerald-500/30 transition focus-within:ring-4"
                    :class="{ 'border-rose-400': error }"
                >
                    <Search
                        class="ml-3 size-5 shrink-0 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <input
                        id="search-number"
                        v-model="number"
                        v-focus="true"
                        inputmode="decimal"
                        autocomplete="off"
                        :placeholder="$t('public.lookup.placeholder')"
                        :aria-invalid="!!error"
                        :aria-describedby="error ? 'search-error' : undefined"
                        class="min-w-0 flex-1 bg-transparent py-3 font-mono text-lg outline-none placeholder:font-sans placeholder:text-muted-foreground"
                        required
                    />
                    <Button
                        type="submit"
                        size="lg"
                        class="rounded-xl"
                        :disabled="processing"
                        data-test="search-submit"
                    >
                        {{ $t('public.lookup.submit') }}
                        <ArrowRight class="size-4" />
                    </Button>
                </div>
                <p
                    v-if="error"
                    id="search-error"
                    class="mt-2 text-sm text-rose-700 dark:text-rose-400"
                    role="alert"
                >
                    {{ error }}
                </p>
                <p class="mt-3 text-sm text-muted-foreground">
                    {{ $t('public.search.try') }}
                    <template v-for="(example, i) in EXAMPLES" :key="example"
                        ><template v-if="i > 0">, </template
                        ><button
                            type="button"
                            class="font-mono underline decoration-dotted underline-offset-4 hover:text-foreground"
                            @click="go(example)"
                        >
                            {{ example }}
                        </button></template
                    >
                </p>
            </form>

            <div
                class="animate-in delay-200 duration-700 fill-mode-both fade-in motion-reduce:animate-none"
            >
                <Button variant="outline" size="lg" as-child>
                    <Link :href="people()" data-test="search-people">
                        <Users class="size-4" />
                        {{ $t('public.search.people') }}
                    </Link>
                </Button>
            </div>

            <aside
                class="mx-auto max-w-xl animate-in rounded-xl border bg-muted/40 p-5 text-left delay-300 duration-700 fill-mode-both fade-in motion-reduce:animate-none"
                data-test="search-cta"
            >
                <p class="font-medium">{{ $t('public.search.ctaTitle') }}</p>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ $t('public.cta.text') }}
                </p>
                <Link
                    :href="home()"
                    class="mt-3 inline-flex items-center gap-1 text-sm font-medium text-emerald-700 hover:underline dark:text-emerald-400"
                    >{{ $t('public.cta.link') }} <ArrowRight class="size-3.5"
                /></Link>
            </aside>
        </div>
    </div>
</template>

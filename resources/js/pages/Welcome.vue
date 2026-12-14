<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    Check,
    FileInput,
    Lock,
    MessagesSquare,
    UsersRound,
    X,
} from '@lucide/vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Button } from '@/components/ui/button';
import SampleHemicycle from '@/components/welcome/SampleHemicycle.vue';
import { login } from '@/routes';

// Public landing page (Phase 8b, D-013). Shows no data from the database;
// signed-in users are sent to their workspace by the server.
const handbook = '/handbuch/';

const before = ['files', 'contacts', 'roster', 'majority'] as const;
const after = ['live', 'contacts', 'roster', 'majority'] as const;
const steps = [
    { key: 'import', icon: FileInput },
    { key: 'assess', icon: UsersRound },
    { key: 'follow', icon: MessagesSquare },
] as const;
const privacy = ['workspaces', 'tracking', 'hosting', 'security'] as const;

const legend = [
    { key: 'for', colour: 'bg-emerald-600', count: 96 },
    { key: 'open', colour: 'border border-dashed border-current', count: 21 },
    { key: 'abstain', colour: 'bg-amber-200', count: 4 },
    { key: 'against', colour: 'bg-rose-600', count: 79 },
] as const;
</script>

<template>
    <Head :title="$t('welcome.pageTitle')" />

    <div class="min-h-svh bg-background text-foreground">
        <header
            class="mx-auto flex max-w-5xl items-center justify-between gap-4 px-6 py-5"
        >
            <span class="flex items-center gap-2 font-semibold">
                <AppLogoIcon class="size-7" />
                {{ $page.props.name }}
            </span>
            <nav class="flex items-center gap-2">
                <Button variant="ghost" as-child>
                    <a :href="handbook">{{ $t('welcome.handbook') }}</a>
                </Button>
                <Button as-child>
                    <Link :href="login()" data-test="login">
                        {{ $t('common.logIn') }}
                    </Link>
                </Button>
            </nav>
        </header>

        <main>
            <section
                class="mx-auto grid max-w-5xl items-center gap-10 px-6 pt-10 pb-16 md:grid-cols-[1.1fr_1fr] md:pt-16"
            >
                <div class="space-y-5">
                    <h1
                        class="text-3xl leading-tight font-semibold tracking-tight text-balance sm:text-4xl"
                    >
                        {{ $t('welcome.hero.title') }}
                    </h1>
                    <p class="text-lg text-muted-foreground">
                        {{ $t('welcome.hero.lead') }}
                    </p>
                    <div class="flex flex-wrap gap-3 pt-2">
                        <Button size="lg" as-child>
                            <Link :href="login()">{{
                                $t('common.logIn')
                            }}</Link>
                        </Button>
                        <Button size="lg" variant="outline" as-child>
                            <a :href="handbook">{{
                                $t('welcome.readHandbook')
                            }}</a>
                        </Button>
                    </div>
                </div>

                <figure
                    class="rounded-xl border bg-card p-5 shadow-sm"
                    :aria-label="$t('welcome.hero.exampleLabel')"
                >
                    <figcaption
                        class="mb-3 flex items-baseline justify-between gap-2 text-sm"
                    >
                        <span class="font-medium">{{
                            $t('welcome.hero.exampleTitle')
                        }}</span>
                        <span class="text-xs text-muted-foreground">{{
                            $t('welcome.hero.exampleNote')
                        }}</span>
                    </figcaption>
                    <SampleHemicycle class="text-foreground" />
                    <ul
                        class="mt-4 grid grid-cols-2 gap-x-4 gap-y-1.5 text-xs sm:grid-cols-4"
                    >
                        <li
                            v-for="item in legend"
                            :key="item.key"
                            class="flex items-center gap-2"
                        >
                            <span
                                class="size-3 shrink-0 rounded-full"
                                :class="item.colour"
                            />
                            <span class="text-muted-foreground">{{
                                $t(`welcome.hero.legend.${item.key}`)
                            }}</span>
                            <span class="ml-auto font-semibold tabular-nums">{{
                                item.count
                            }}</span>
                        </li>
                    </ul>
                </figure>
            </section>

            <section class="border-y bg-muted/40">
                <div class="mx-auto max-w-5xl px-6 py-16">
                    <h2 class="text-2xl font-semibold tracking-tight">
                        {{ $t('welcome.compare.title') }}
                    </h2>
                    <div class="mt-8 grid gap-6 md:grid-cols-2">
                        <div class="rounded-xl border bg-background p-6">
                            <h3 class="font-medium text-muted-foreground">
                                {{ $t('welcome.compare.beforeTitle') }}
                            </h3>
                            <ul class="mt-4 space-y-3">
                                <li
                                    v-for="key in before"
                                    :key="key"
                                    class="flex gap-3"
                                >
                                    <X
                                        class="mt-0.5 size-5 shrink-0 text-rose-600"
                                        aria-hidden="true"
                                    />
                                    <span>{{
                                        $t(`welcome.compare.before.${key}`)
                                    }}</span>
                                </li>
                            </ul>
                        </div>
                        <div
                            class="rounded-xl border border-emerald-600/40 bg-background p-6"
                        >
                            <h3 class="font-medium">
                                {{ $t('welcome.compare.afterTitle') }}
                            </h3>
                            <ul class="mt-4 space-y-3">
                                <li
                                    v-for="key in after"
                                    :key="key"
                                    class="flex gap-3"
                                >
                                    <Check
                                        class="mt-0.5 size-5 shrink-0 text-emerald-600"
                                        aria-hidden="true"
                                    />
                                    <span>{{
                                        $t(`welcome.compare.after.${key}`)
                                    }}</span>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </section>

            <section class="mx-auto max-w-5xl px-6 py-16">
                <h2 class="text-2xl font-semibold tracking-tight">
                    {{ $t('welcome.steps.title') }}
                </h2>
                <ol class="mt-8 grid gap-8 md:grid-cols-3">
                    <li
                        v-for="(step, index) in steps"
                        :key="step.key"
                        class="space-y-3"
                    >
                        <div class="flex items-center gap-3">
                            <span
                                class="flex size-9 items-center justify-center rounded-full bg-primary text-sm font-semibold text-primary-foreground"
                            >
                                {{ index + 1 }}
                            </span>
                            <component
                                :is="step.icon"
                                class="size-5 text-muted-foreground"
                                aria-hidden="true"
                            />
                        </div>
                        <h3 class="font-medium">
                            {{ $t(`welcome.steps.${step.key}.title`) }}
                        </h3>
                        <p class="text-muted-foreground">
                            {{ $t(`welcome.steps.${step.key}.text`) }}
                        </p>
                    </li>
                </ol>
                <p class="mt-10 text-muted-foreground">
                    {{ $t('welcome.steps.views') }}
                </p>
            </section>

            <section class="border-t bg-muted/40">
                <div
                    class="mx-auto grid max-w-5xl gap-8 px-6 py-16 md:grid-cols-[1fr_1.4fr]"
                >
                    <div class="space-y-3">
                        <Lock
                            class="size-6 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <h2 class="text-2xl font-semibold tracking-tight">
                            {{ $t('welcome.privacy.title') }}
                        </h2>
                        <p class="text-muted-foreground">
                            {{ $t('welcome.privacy.lead') }}
                        </p>
                    </div>
                    <ul class="grid gap-4 sm:grid-cols-2">
                        <li
                            v-for="key in privacy"
                            :key="key"
                            class="rounded-xl border bg-background p-5"
                        >
                            <h3 class="font-medium">
                                {{ $t(`welcome.privacy.${key}.title`) }}
                            </h3>
                            <p class="mt-1 text-sm text-muted-foreground">
                                {{ $t(`welcome.privacy.${key}.text`) }}
                            </p>
                        </li>
                    </ul>
                </div>
            </section>

            <section class="mx-auto max-w-5xl px-6 py-16 text-center">
                <h2 class="text-2xl font-semibold tracking-tight">
                    {{ $t('welcome.access.title') }}
                </h2>
                <p class="mx-auto mt-3 max-w-2xl text-muted-foreground">
                    {{ $t('welcome.access.text') }}
                </p>
                <div class="mt-6 flex flex-wrap justify-center gap-3">
                    <Button size="lg" as-child>
                        <Link :href="login()">{{ $t('common.logIn') }}</Link>
                    </Button>
                    <Button size="lg" variant="outline" as-child>
                        <a :href="handbook">{{ $t('welcome.readHandbook') }}</a>
                    </Button>
                </div>
            </section>
        </main>

        <footer class="border-t">
            <div
                class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-3 px-6 py-6 text-sm text-muted-foreground"
            >
                <span class="flex items-center gap-2">
                    <AppLogoIcon class="size-4" />
                    {{ $page.props.name }} – {{ $t('app.tagline') }}
                </span>
                <span class="flex gap-4">
                    <a :href="handbook" class="hover:text-foreground">{{
                        $t('welcome.handbook')
                    }}</a>
                    <Link :href="login()" class="hover:text-foreground">{{
                        $t('common.logIn')
                    }}</Link>
                </span>
            </div>
        </footer>
    </div>
</template>

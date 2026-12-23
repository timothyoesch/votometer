<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import InputError from '@/components/InputError.vue';
import LoadingState from '@/components/public/LoadingState.vue';
import VotometerCta from '@/components/public/VotometerCta.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate, formatDateTime } from '@/composables/useFormat';
import { useLoadingPoll } from '@/composables/useLoadingPoll';
import { t } from '@/i18n';
import { store as subscribe } from '@/routes/public/subscriptions';

type Texts = {
    submitted: string | null;
    reason: string | null;
    councilResponse: string | null;
    councilProposal: string | null;
    councilProposalDate: string | null;
    initialSituation: string | null;
};

/** Public page of a Geschäft (D-109): official data only. */
const props = defineProps<{
    shortNumber: string;
    state: 'ready' | 'loading' | 'throttled' | 'failed' | 'missing';
    affair: {
        shortNumber: string;
        title: string;
        type: string | null;
        status: string | null;
        statusDate: string | null;
        submissionDate: string | null;
        submittedBy: string | null;
        submissionCouncil: string | null;
        firstCouncil: string | null;
        department: string | null;
        texts: Texts;
        bills: { number: number; title: string | null }[];
        rapporteurs: {
            name: string;
            personNumber: number;
            bill: number | null;
        }[];
        verlauf: {
            date: string;
            body: string | null;
            bill: number | null;
            text: string | null;
        }[];
        curiaVistaUrl: string;
    } | null;
    results:
        | {
              key: string;
              council: string;
              votedAt: string | null;
              subject: string | null;
              meaningYes: string | null;
              meaningNo: string | null;
              number: string | null;
              url: string;
          }[]
        | null;
}>();

useLoadingPoll(
    computed(
        () =>
            props.state === 'loading' ||
            (props.state === 'ready' && props.results === null),
    ),
    ['affair', 'results', 'state'],
);

const texts = computed(() => {
    const official = props.affair?.texts;
    if (!official) return [];

    return [
        { key: 'submitted', html: official.submitted, meta: null },
        { key: 'reason', html: official.reason, meta: null },
        { key: 'councilResponse', html: official.councilResponse, meta: null },
        {
            key: 'councilProposal',
            html: official.councilProposal,
            meta: official.councilProposalDate
                ? formatDate(official.councilProposalDate)
                : null,
        },
        {
            key: 'initialSituation',
            html: official.initialSituation,
            meta: null,
        },
    ].filter((text) => text.html);
});

const form = useForm({ email: '', website: '' });
const honeypot = reactive({ label: t('public.subscribe.honeypot') });
const submit = () =>
    form.post(subscribe(props.shortNumber).url, {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
</script>

<template>
    <Head
        :title="affair ? `${affair.shortNumber} ${affair.title}` : shortNumber"
    />

    <div class="space-y-8 py-4">
        <template v-if="!affair">
            <h1 class="text-xl font-semibold">{{ shortNumber }}</h1>
            <LoadingState :state="state" />
        </template>

        <template v-else>
            <header class="space-y-2">
                <p class="text-sm text-muted-foreground">
                    <span class="font-mono">{{ affair.shortNumber }}</span>
                    <template v-if="affair.type"> · {{ affair.type }}</template>
                </p>
                <h1 class="text-2xl font-semibold tracking-tight text-balance">
                    {{ affair.title }}
                </h1>
                <p class="flex flex-wrap items-center gap-2 text-sm">
                    <Badge
                        v-if="affair.status"
                        variant="secondary"
                        data-test="status"
                        >{{ affair.status }}</Badge
                    >
                    <span
                        v-if="affair.statusDate"
                        class="text-muted-foreground"
                        >{{ formatDate(affair.statusDate) }}</span
                    >
                </p>
                <dl class="grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                    <div v-if="affair.submittedBy">
                        <dt class="inline text-muted-foreground">
                            {{ $t('public.affair.submittedBy') }}:
                        </dt>
                        <dd class="inline">{{ affair.submittedBy }}</dd>
                    </div>
                    <div v-if="affair.submissionDate">
                        <dt class="inline text-muted-foreground">
                            {{ $t('public.affair.submitted') }}:
                        </dt>
                        <dd class="inline">
                            {{ formatDate(affair.submissionDate) }}
                        </dd>
                    </div>
                    <div v-if="affair.firstCouncil">
                        <dt class="inline text-muted-foreground">
                            {{ $t('public.affair.firstCouncil') }}:
                        </dt>
                        <dd class="inline">{{ affair.firstCouncil }}</dd>
                    </div>
                    <div v-if="affair.department">
                        <dt class="inline text-muted-foreground">
                            {{ $t('public.affair.department') }}:
                        </dt>
                        <dd class="inline">{{ affair.department }}</dd>
                    </div>
                </dl>
            </header>

            <section class="space-y-3" data-test="results">
                <h2 class="text-lg font-medium">
                    {{ $t('public.affair.results') }}
                </h2>
                <LoadingState v-if="results === null" state="loading" />
                <p
                    v-else-if="results.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    {{ $t('public.affair.noResults') }}
                </p>
                <ul v-else class="divide-y rounded-lg border text-sm">
                    <li v-for="result in results" :key="result.key">
                        <Link
                            :href="result.url"
                            class="flex flex-wrap items-baseline gap-x-3 gap-y-1 p-3 hover:bg-muted/50"
                            data-test="result-link"
                        >
                            <Badge variant="outline">{{
                                result.council
                            }}</Badge>
                            <span class="min-w-0 flex-1 font-medium">{{
                                result.subject ?? $t('public.result.title')
                            }}</span>
                            <span
                                v-if="result.votedAt"
                                class="text-xs text-muted-foreground"
                                >{{ formatDateTime(result.votedAt) }}</span
                            >
                            <span
                                v-if="result.meaningYes || result.meaningNo"
                                class="w-full text-xs text-muted-foreground"
                                >{{ $t('tally.stances.yes') }}:
                                {{ result.meaningYes ?? '–' }} ·
                                {{ $t('tally.stances.no') }}:
                                {{ result.meaningNo ?? '–' }}</span
                            >
                        </Link>
                    </li>
                </ul>
            </section>

            <section
                v-if="affair.verlauf.length"
                class="space-y-3"
                data-test="verlauf"
            >
                <h2 class="text-lg font-medium">
                    {{ $t('public.affair.verlauf') }}
                </h2>
                <ol class="space-y-2 border-l pl-4 text-sm">
                    <li v-for="(step, i) in affair.verlauf" :key="i">
                        <p class="text-xs text-muted-foreground">
                            {{ formatDate(step.date) }}
                            <template v-if="step.body">
                                · {{ step.body }}</template
                            >
                            <template v-if="step.bill">
                                ·
                                {{
                                    $t('public.affair.bill', {
                                        number: step.bill,
                                    })
                                }}</template
                            >
                        </p>
                        <p>{{ step.text }}</p>
                    </li>
                </ol>
            </section>

            <section
                v-for="text in texts"
                :key="text.key"
                class="max-w-prose space-y-2"
                data-test="official-text"
            >
                <h2 class="font-medium">
                    {{ $t(`affairs.texts.${text.key}`) }}
                    <span
                        v-if="text.meta"
                        class="text-sm font-normal text-muted-foreground"
                        >({{ text.meta }})</span
                    >
                </h2>
                <!-- eslint-disable-next-line vue/no-v-html -- sanitised on import (ParliamentHtml) -->
                <div class="prose-official" v-html="text.html" />
            </section>

            <section v-if="affair.rapporteurs.length" class="space-y-1 text-sm">
                <h2 class="font-medium">
                    {{ $t('public.affair.rapporteurs') }}
                </h2>
                <p>
                    <template v-for="(r, i) in affair.rapporteurs" :key="i"
                        ><template v-if="i > 0">, </template
                        >{{ r.name }}</template
                    >
                </p>
            </section>

            <section
                class="space-y-3 rounded-lg border p-4"
                data-test="subscribe"
            >
                <h2 class="font-medium">{{ $t('public.subscribe.title') }}</h2>
                <p class="text-sm text-muted-foreground">
                    {{ $t('public.subscribe.help') }}
                </p>
                <form
                    class="flex flex-wrap items-start gap-2"
                    @submit.prevent="submit"
                >
                    <div class="grid gap-1">
                        <label for="subscribe-email" class="sr-only">{{
                            $t('public.subscribe.email')
                        }}</label>
                        <Input
                            id="subscribe-email"
                            v-model="form.email"
                            type="email"
                            autocomplete="email"
                            required
                            maxlength="254"
                            :placeholder="$t('public.subscribe.email')"
                            class="w-72"
                        />
                        <InputError :message="form.errors.email" />
                    </div>
                    <!-- Honeypot: hidden from people, filled in by bots. -->
                    <div class="absolute -left-[9999px]" aria-hidden="true">
                        <label for="subscribe-website">{{
                            honeypot.label
                        }}</label>
                        <input
                            id="subscribe-website"
                            v-model="form.website"
                            type="text"
                            tabindex="-1"
                            autocomplete="off"
                        />
                    </div>
                    <Button
                        type="submit"
                        :disabled="form.processing"
                        data-test="subscribe-submit"
                        >{{ $t('public.subscribe.submit') }}</Button
                    >
                </form>
                <p class="text-xs text-muted-foreground">
                    {{ $t('public.subscribe.privacy') }}
                    <a
                        href="/handbuch/datenschutz#offentliche-abonnements"
                        class="underline"
                        >{{ $t('public.footer.privacy') }}</a
                    >
                </p>
            </section>

            <p class="text-xs text-muted-foreground">
                {{ $t('public.affair.source') }}
                <a
                    :href="affair.curiaVistaUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="underline"
                    >Curia Vista</a
                >
            </p>

            <VotometerCta />
        </template>
    </div>
</template>

<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import LoadingState from '@/components/public/LoadingState.vue';
import VotometerCta from '@/components/public/VotometerCta.vue';
import ResultViews from '@/components/results/ResultViews.vue';
import { Badge } from '@/components/ui/badge';
import { formatDateTime } from '@/composables/useFormat';
import { useLoadingPoll } from '@/composables/useLoadingPoll';
import { show as showPerson } from '@/routes/public/people';
import type { ResultMember, SeatMap } from '@/types';

/** Public page of one official result (D-109), in all views (D-097). */
const props = defineProps<{
    affair: { shortNumber: string; title: string; url: string };
    key: string;
    state: 'ready' | 'loading' | 'throttled';
    result: {
        council: string;
        votedAt: string | null;
        subject: string | null;
        meaningYes: string | null;
        meaningNo: string | null;
        number: string | null;
        yes: number;
        no: number;
        abstain: number;
        absent: number;
        source: string;
    } | null;
    members?: (ResultMember & { personNumber: number })[];
    committees?: { id: number; name: string; title: string }[];
    seatMap?: SeatMap | null;
}>();

useLoadingPoll(
    computed(() => props.state === 'loading'),
    [],
);

const openPerson = (id: number) => {
    const member = props.members?.find((m) => m.id === id);
    if (member) router.visit(showPerson(member.personNumber).url);
};
</script>

<template>
    <Head
        :title="`${affair.shortNumber}: ${result?.subject ?? $t('public.result.title')}`"
    />

    <div class="space-y-6 py-4">
        <p class="text-sm">
            <Link :href="affair.url" class="underline underline-offset-4"
                ><span class="font-mono">{{ affair.shortNumber }}</span>
                {{ affair.title }}</Link
            >
        </p>

        <LoadingState v-if="!result" :state="state" />

        <template v-else>
            <header class="space-y-2">
                <h1
                    class="flex flex-wrap items-center gap-2 text-2xl font-semibold tracking-tight"
                >
                    <Badge>{{ result.council }}</Badge>
                    {{ result.subject ?? $t('public.result.title') }}
                </h1>
                <p class="text-sm text-muted-foreground">
                    <template v-if="result.votedAt">{{
                        formatDateTime(result.votedAt)
                    }}</template>
                    <template v-if="result.number">
                        ·
                        {{
                            $t('public.result.number', {
                                number: result.number,
                            })
                        }}</template
                    >
                </p>
                <p v-if="result.meaningYes || result.meaningNo" class="text-sm">
                    {{ $t('tally.stances.yes') }}:
                    {{ result.meaningYes ?? '–' }} ·
                    {{ $t('tally.stances.no') }}: {{ result.meaningNo ?? '–' }}
                </p>
                <p
                    class="text-lg font-semibold tabular-nums"
                    data-test="totals"
                >
                    {{ result.yes }} {{ $t('tally.stances.yes') }} :
                    {{ result.no }}
                    {{ $t('tally.stances.no') }}
                    <span class="text-sm font-normal text-muted-foreground"
                        >({{
                            $t('public.result.rest', {
                                abstain: result.abstain,
                                absent: result.absent,
                            })
                        }})</span
                    >
                </p>
            </header>

            <section class="space-y-3">
                <h2 class="font-medium">{{ $t('results.show.members') }}</h2>
                <ResultViews
                    :members="members ?? []"
                    :committees="committees ?? []"
                    :seat-map="seatMap ?? null"
                    @open="openPerson"
                />
                <p class="text-xs text-muted-foreground">
                    {{ $t('public.result.openHelp') }}
                </p>
            </section>

            <p class="text-xs text-muted-foreground">
                {{
                    result.source === 'openparldata'
                        ? $t('results.sources.openparldata')
                        : $t('results.sources.odata')
                }}
                · {{ $t('tally.portraitCredit') }}
            </p>

            <VotometerCta />
        </template>
    </div>
</template>

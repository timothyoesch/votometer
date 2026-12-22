<script setup lang="ts">
import { computed } from 'vue';
import type { Outcome, Tally } from '@/lib/tally';

const props = defineProps<{ tally: Tally }>();

const resultText = (o: Outcome) => {
    if (o.result === 'tie') return 'tie';
    return `${o.narrow ? 'narrow_' : ''}${o.result}`;
};

const expected = computed(() => props.tally.expected);
const marginText = computed(() => {
    const m = expected.value.margin;
    return m > 0
        ? { key: 'tally.headline.lead', count: m }
        : { key: 'tally.headline.missing', count: -m };
});
const tone = computed(() =>
    expected.value.for_us === null
        ? 'border-amber-400'
        : expected.value.for_us
          ? 'border-emerald-500'
          : 'border-rose-500',
);
</script>

<template>
    <section
        class="rounded-xl border-l-4 bg-card p-4 shadow-xs"
        :class="tone"
        data-test="tally-headline"
        aria-live="polite"
    >
        <p class="text-sm text-muted-foreground">
            {{ $t('tally.headline.expected') }}
        </p>
        <p class="mt-1 flex flex-wrap items-baseline gap-x-3 gap-y-1">
            <span class="text-3xl font-semibold tabular-nums">
                {{ tally.headline.yes }} {{ $t('tally.stances.yes') }} :
                {{ tally.headline.no }} {{ $t('tally.stances.no') }}
            </span>
            <span class="text-sm text-muted-foreground">
                ({{
                    $t('tally.headline.rest', {
                        abstain: tally.headline.abstain,
                        open: tally.headline.open,
                        absent: tally.headline.absent,
                    })
                }})
            </span>
        </p>
        <p class="mt-2 font-medium">
            → {{ $t(`tally.results.${resultText(expected)}`) }}
            <template v-if="expected.by_president">{{
                $t('tally.headline.byPresident')
            }}</template>
            <span
                v-if="expected.for_us !== null"
                class="ml-1 text-sm font-normal"
                :class="
                    expected.for_us
                        ? 'text-emerald-700 dark:text-emerald-400'
                        : 'text-rose-700 dark:text-rose-400'
                "
            >
                ·
                {{
                    $t(
                        marginText.key,
                        { count: marginText.count },
                        marginText.count,
                    )
                }}
            </span>
        </p>

        <dl
            class="mt-3 grid gap-x-6 gap-y-1 text-xs text-muted-foreground sm:grid-cols-2 lg:grid-cols-4"
        >
            <div>
                <dt class="inline">{{ $t('tally.headline.firm') }}:</dt>
                <dd class="inline tabular-nums">
                    {{ tally.firm.yes }} : {{ tally.firm.no }} ·
                    {{ $t(`tally.results.${resultText(tally.firm)}`) }}
                </dd>
            </div>
            <div>
                <dt class="inline">{{ $t('tally.headline.best') }}:</dt>
                <dd class="inline tabular-nums">
                    {{ tally.best.yes }} : {{ tally.best.no }} ·
                    {{ $t(`tally.results.${resultText(tally.best)}`) }}
                </dd>
            </div>
            <div>
                <dt class="inline">{{ $t('tally.headline.worst') }}:</dt>
                <dd class="inline tabular-nums">
                    {{ tally.worst.yes }} : {{ tally.worst.no }} ·
                    {{ $t(`tally.results.${resultText(tally.worst)}`) }}
                </dd>
            </div>
            <div v-if="tally.threshold">
                <dt class="inline">{{ $t('tally.headline.threshold') }}:</dt>
                <dd class="inline tabular-nums">{{ tally.threshold }}</dd>
            </div>
            <div v-if="tally.president">
                <dt class="inline">
                    {{
                        $t(
                            tally.chair_votes
                                ? 'tally.headline.presidentVotes'
                                : 'tally.headline.president',
                        )
                    }}:
                </dt>
                <dd class="inline">
                    {{ $t(`tally.stances.${tally.president.stance}`) }}
                </dd>
            </div>
            <div v-if="tally.vacant > 0">
                <dt class="inline">{{ $t('tally.headline.vacant') }}:</dt>
                <dd class="inline tabular-nums">{{ tally.vacant }}</dd>
            </div>
        </dl>
    </section>
</template>

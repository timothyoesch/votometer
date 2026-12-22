<script setup lang="ts">
import { ref, watch } from 'vue';
import { getJson } from '@/lib/http';
import type { InterestSummary } from '@/types';

/**
 * Interessenbindungen in the member dialog, shortened (D-100): the first
 * ties of the register and Lobbywatch's counts, loaded on demand.
 */
const props = defineProps<{
    url: string;
    personId: number;
    /** Person page, tab «Interessenbindungen»; null for guests. */
    personUrl: string | null;
}>();

const summary = ref<InterestSummary | null>(null);
const failed = ref(false);

watch(
    () => props.personId,
    async (id) => {
        summary.value = null;
        failed.value = false;
        try {
            const result = await getJson<InterestSummary>(
                `${props.url}?person=${id}`,
            );
            if (id === props.personId) summary.value = result;
        } catch {
            failed.value = true;
        }
    },
    { immediate: true },
);
</script>

<template>
    <details class="group space-y-2" data-test="interests-section">
        <summary
            class="cursor-pointer text-sm font-medium marker:text-muted-foreground"
        >
            {{ $t('interests.title') }}
            <span class="text-muted-foreground tabular-nums"
                >({{ summary === null ? '…' : summary.register.total }})</span
            >
        </summary>

        <p v-if="failed" class="text-xs text-muted-foreground">–</p>
        <p v-else-if="summary === null" class="text-xs text-muted-foreground">
            {{ $t('interests.loading') }}
        </p>
        <div v-else class="space-y-2 text-xs">
            <p
                v-if="summary.register.total === 0"
                class="text-muted-foreground"
            >
                {{ $t('interests.noRegister') }}
            </p>
            <ul v-else class="space-y-0.5" data-test="interests-register">
                <li v-for="(tie, i) in summary.register.items" :key="i">
                    {{ tie.organisation
                    }}<span class="text-muted-foreground"
                        ><template v-if="tie.role"> · {{ tie.role }}</template>
                        ·
                        {{
                            tie.paid
                                ? $t('interests.paid')
                                : $t('interests.unpaid')
                        }}</span
                    >
                </li>
                <li
                    v-if="
                        summary.register.total > summary.register.items.length
                    "
                    class="text-muted-foreground"
                >
                    {{
                        $t(
                            'interests.more',
                            {
                                count:
                                    summary.register.total -
                                    summary.register.items.length,
                            },
                            summary.register.total -
                                summary.register.items.length,
                        )
                    }}
                </li>
            </ul>
            <p class="text-[11px] text-muted-foreground">
                <a
                    :href="summary.register.sourceUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="hover:underline"
                    >{{ $t('interests.registerSource') }}</a
                >
            </p>

            <p data-test="interests-lobbywatch">
                <strong class="font-medium">{{
                    $t('interests.lobbywatch')
                }}</strong
                >:
                <template v-if="summary.lobbywatch.listed">
                    {{ summary.lobbywatch.total }} ·
                    {{ $t('interests.effectiveness') }}
                    {{ $t('interests.countsLine', summary.lobbywatch.counts)
                    }}<template v-if="summary.lobbywatch.branches.length">
                        · {{ $t('interests.branches') }}:
                        {{
                            summary.lobbywatch.branches
                                .map((b) => `${b.name} (${b.count})`)
                                .join(', ')
                        }}</template
                    >
                </template>
                <template v-else>{{ $t('interests.notListed') }}</template>
            </p>
            <p class="text-[11px] text-muted-foreground">
                <a
                    :href="summary.lobbywatch.url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="hover:underline"
                    data-test="lobbywatch-link"
                    >{{
                        summary.lobbywatch.listed
                            ? $t('interests.profile')
                            : $t('interests.search')
                    }}</a
                >
                · {{ $t('interests.lobbywatchSource') }}
            </p>
            <p v-if="personUrl">
                <a
                    :href="`${personUrl}?tab=interessen`"
                    class="underline"
                    data-test="interests-person-link"
                    >{{ $t('interests.showAll') }}</a
                >
            </p>
        </div>
    </details>
</template>

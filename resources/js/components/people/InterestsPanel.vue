<script setup lang="ts">
import { computed, ref } from 'vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Badge } from '@/components/ui/badge';
import { formatDate } from '@/composables/useFormat';
import { t } from '@/i18n';
import type { Effectiveness, PersonInterests } from '@/types';

/**
 * Interessenbindungen on the person page (D-100): the parliament's register
 * and, separately, Lobbywatch.ch with its own sources and licence.
 */
const props = defineProps<{ interests: PersonInterests }>();

const LICENCE_URL = 'https://creativecommons.org/licenses/by-sa/4.0/deed.de';

const branch = ref('');
const branchOptions = computed(() => {
    const options: Record<string, string> = {
        '': t('interests.allBranches'),
    };
    for (const b of props.interests.lobbywatch.branches) {
        options[b.name] = `${b.name} (${b.count})`;
    }
    return options;
});
const lobbywatchItems = computed(() =>
    branch.value === ''
        ? props.interests.lobbywatch.items
        : props.interests.lobbywatch.items.filter(
              (i) => i.branch === branch.value,
          ),
);

const levelClass: Record<Effectiveness, string> = {
    hoch: 'bg-rose-100 text-rose-900 dark:bg-rose-950 dark:text-rose-200',
    mittel: 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200',
    tief: 'bg-muted text-muted-foreground',
};
</script>

<template>
    <div class="space-y-8">
        <section class="space-y-3" data-test="register">
            <header class="space-y-1">
                <h2 class="text-base font-semibold">
                    {{ $t('interests.register') }}
                    <span class="text-muted-foreground tabular-nums">{{
                        interests.register.items.length
                    }}</span>
                </h2>
                <p class="text-sm text-muted-foreground">
                    {{ $t('interests.registerHelp') }}
                </p>
            </header>
            <p
                v-if="interests.register.items.length === 0"
                class="text-sm text-muted-foreground"
            >
                {{ $t('interests.noRegister') }}
            </p>
            <ul v-else class="divide-y rounded-lg border text-sm">
                <li
                    v-for="(tie, i) in interests.register.items"
                    :key="i"
                    class="flex flex-wrap items-baseline gap-x-2 gap-y-1 p-3"
                >
                    <span class="min-w-0 flex-1">
                        <span class="font-medium">{{ tie.organisation }}</span>
                        <span class="block text-muted-foreground">{{
                            [tie.legalForm, tie.role]
                                .filter(Boolean)
                                .join(' · ')
                        }}</span>
                    </span>
                    <Badge :variant="tie.paid ? 'default' : 'outline'">{{
                        tie.paid ? $t('interests.paid') : $t('interests.unpaid')
                    }}</Badge>
                </li>
            </ul>
            <p class="text-xs text-muted-foreground">
                <a
                    :href="interests.register.sourceUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="hover:underline"
                    >{{ $t('interests.registerSource') }}</a
                ><template v-if="interests.register.updatedAt"
                    >,
                    {{
                        $t('interests.updated', {
                            date: formatDate(interests.register.updatedAt),
                        })
                    }}</template
                >
            </p>
        </section>

        <section class="space-y-3" data-test="lobbywatch">
            <header class="space-y-1">
                <h2 class="text-base font-semibold">
                    {{ $t('interests.lobbywatch') }}
                    <span class="text-muted-foreground tabular-nums">{{
                        interests.lobbywatch.total
                    }}</span>
                </h2>
                <p class="text-sm text-muted-foreground">
                    {{ $t('interests.lobbywatchHelp') }}
                </p>
            </header>

            <p v-if="!interests.lobbywatch.listed" class="text-sm">
                {{ $t('interests.notListed') }}
                <a
                    :href="interests.lobbywatch.url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="underline"
                    data-test="lobbywatch-link"
                    >{{ $t('interests.search') }}</a
                >
            </p>
            <template v-else>
                <div class="flex flex-wrap items-center gap-3 text-sm">
                    <span data-test="lobbywatch-counts">
                        {{ $t('interests.effectiveness') }}:
                        {{
                            $t(
                                'interests.countsLine',
                                interests.lobbywatch.counts,
                            )
                        }}
                    </span>
                    <label
                        v-if="interests.lobbywatch.branches.length"
                        class="ml-auto flex items-center gap-2"
                    >
                        <span class="sr-only">{{
                            $t('interests.filterBranch')
                        }}</span>
                        <NativeSelect
                            v-model="branch"
                            :options="branchOptions"
                            class="w-auto"
                            data-test="branch-filter"
                        />
                    </label>
                </div>
                <p
                    v-if="interests.lobbywatch.items.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    {{ $t('interests.noLobbywatch') }}
                </p>
                <ul
                    v-else
                    class="divide-y rounded-lg border text-sm"
                    data-test="lobbywatch-items"
                >
                    <li
                        v-for="(tie, i) in lobbywatchItems"
                        :key="i"
                        class="flex flex-wrap items-baseline gap-x-2 gap-y-1 p-3"
                    >
                        <span class="min-w-0 flex-1">
                            <span class="font-medium">{{
                                tie.organisation
                            }}</span>
                            <span class="block text-muted-foreground">{{
                                [tie.legalForm, tie.role, tie.compensation]
                                    .filter(Boolean)
                                    .join(' · ')
                            }}</span>
                            <span
                                v-if="tie.branch"
                                class="block text-xs text-muted-foreground"
                                >{{
                                    [tie.branch, tie.lobbyGroup]
                                        .filter(Boolean)
                                        .join(' › ')
                                }}</span
                            >
                        </span>
                        <span
                            v-if="tie.effectiveness"
                            class="rounded-full px-2 py-0.5 text-xs"
                            :class="levelClass[tie.effectiveness]"
                            :title="$t('interests.effectiveness')"
                            >{{
                                $t(`interests.levels.${tie.effectiveness}`)
                            }}</span
                        >
                    </li>
                </ul>

                <div class="space-y-2" data-test="guests">
                    <h3 class="text-sm font-semibold">
                        {{ $t('interests.guests') }}
                        <span class="font-normal text-muted-foreground"
                            >({{ $t('interests.guestsLabel') }})</span
                        >
                    </h3>
                    <p class="text-sm text-muted-foreground">
                        {{ $t('interests.guestsHelp') }}
                    </p>
                    <p
                        v-if="interests.lobbywatch.guests.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        {{ $t('interests.noGuests') }}
                    </p>
                    <ul v-else class="divide-y rounded-lg border text-sm">
                        <li
                            v-for="guest in interests.lobbywatch.guests"
                            :key="guest.name"
                            class="space-y-1 p-3"
                        >
                            <p>
                                <span class="font-medium">{{ guest.name }}</span
                                ><span
                                    v-if="guest.function"
                                    class="text-muted-foreground"
                                >
                                    · {{ guest.function }}</span
                                >
                            </p>
                            <p
                                v-if="guest.mandates.length === 0"
                                class="text-xs text-muted-foreground"
                            >
                                {{ $t('interests.noMandates') }}
                            </p>
                            <ul v-else class="text-xs text-muted-foreground">
                                <li v-for="(m, j) in guest.mandates" :key="j">
                                    {{
                                        [m.organisation, m.role, m.branch]
                                            .filter(Boolean)
                                            .join(' · ')
                                    }}
                                </li>
                            </ul>
                        </li>
                    </ul>
                </div>
            </template>

            <p class="text-xs text-muted-foreground">
                <a
                    v-if="interests.lobbywatch.listed"
                    :href="interests.lobbywatch.url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="hover:underline"
                    data-test="lobbywatch-link"
                    >{{ $t('interests.profile') }}</a
                ><template v-if="interests.lobbywatch.listed"> · </template
                >{{ $t('interests.lobbywatchSource') }} (<a
                    :href="LICENCE_URL"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="hover:underline"
                    >{{ $t('interests.licence') }}</a
                >)
            </p>
        </section>
    </div>
</template>

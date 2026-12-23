<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import NativeSelect from '@/components/NativeSelect.vue';
import VotometerCta from '@/components/public/VotometerCta.vue';
import { Input } from '@/components/ui/input';
import { t } from '@/i18n';
import { matches } from '@/lib/search';
import { show } from '@/routes/public/people';

type Member = {
    personNumber: number;
    name: string;
    lastName: string;
    firstName: string;
    council: string;
    canton: string | null;
    parlGroup: { abbreviation: string; name: string; color: string } | null;
    party: string | null;
    portrait: string | null;
};

/** Today's Ratsmitglieder (D-109): search, council, Fraktion, Kanton. */
const props = defineProps<{ members: Member[] }>();

const query = ref('');
const council = ref('');
const group = ref('');
const canton = ref('');

const uniq = (values: (string | null | undefined)[]) =>
    [...new Set(values.filter((v): v is string => !!v))].sort((a, b) =>
        a.localeCompare(b, 'de'),
    );
const all = (label: string, values: string[]) =>
    Object.fromEntries([['', label], ...values.map((v) => [v, v])]);

const options = computed(() => ({
    council: all(t('public.people.allCouncils'), ['NR', 'SR']),
    group: all(
        t('public.people.allGroups'),
        uniq(props.members.map((m) => m.parlGroup?.abbreviation)),
    ),
    canton: all(
        t('public.people.allCantons'),
        uniq(props.members.map((m) => m.canton)),
    ),
}));

const shown = computed(() => {
    return props.members.filter(
        (m) =>
            matches(`${m.name} ${m.party ?? ''}`, query.value) &&
            (!council.value || m.council === council.value) &&
            (!group.value || m.parlGroup?.abbreviation === group.value) &&
            (!canton.value || m.canton === canton.value),
    );
});
</script>

<template>
    <Head :title="t('public.people.title')" />

    <div class="space-y-4 py-4">
        <h1 class="text-2xl font-semibold tracking-tight">
            {{ $t('public.people.title') }}
        </h1>
        <p class="text-sm text-muted-foreground">
            {{ $t('public.people.help') }}
        </p>

        <div class="grid gap-2 sm:grid-cols-4" data-test="people-filters">
            <Input
                v-model="query"
                :placeholder="$t('public.people.search')"
                :aria-label="$t('public.people.search')"
            />
            <NativeSelect
                v-model="council"
                :options="options.council"
                :aria-label="$t('public.people.council')"
            />
            <NativeSelect
                v-model="group"
                :options="options.group"
                :aria-label="$t('public.people.group')"
            />
            <NativeSelect
                v-model="canton"
                :options="options.canton"
                :aria-label="$t('public.people.canton')"
            />
        </div>

        <p class="text-xs text-muted-foreground" aria-live="polite">
            {{
                $t('public.people.count', { count: shown.length }, shown.length)
            }}
        </p>

        <ul class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
            <li v-for="m in shown" :key="m.personNumber">
                <Link
                    :href="show(m.personNumber)"
                    class="flex items-center gap-3 rounded-lg border p-2 hover:bg-muted/50"
                    data-test="person"
                >
                    <img
                        v-if="m.portrait"
                        :src="m.portrait"
                        alt=""
                        loading="lazy"
                        class="size-10 rounded-full object-cover"
                    />
                    <span class="min-w-0">
                        <span class="block truncate font-medium">{{
                            m.name
                        }}</span>
                        <span class="block text-xs text-muted-foreground">
                            <span
                                v-if="m.parlGroup"
                                class="mr-1 inline-block size-2 rounded-full"
                                :style="{ backgroundColor: m.parlGroup.color }"
                            />{{ m.parlGroup?.abbreviation ?? '–' }} ·
                            {{ m.party ?? '–' }} · {{ m.canton ?? '–' }} ·
                            {{ m.council }}
                        </span>
                    </span>
                </Link>
            </li>
        </ul>

        <p class="text-xs text-muted-foreground">
            {{ $t('results.sources.odata') }} · {{ $t('tally.portraitCredit') }}
        </p>
        <VotometerCta />
    </div>
</template>

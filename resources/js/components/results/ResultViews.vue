<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import GroupedView from '@/components/tally/GroupedView.vue';
import type { Group } from '@/components/tally/GroupedView.vue';
import HemicycleView from '@/components/tally/HemicycleView.vue';
import { Input } from '@/components/ui/input';
import { stanceStyle } from '@/composables/useStanceStyle';
import { t } from '@/i18n';
import { decisionStance } from '@/lib/results';
import type { Stance } from '@/lib/tally';
import type { ResultMember, SeatMap } from '@/types';

/**
 * An official result in the views of a vote (D-097): list, Fraktion, Kanton,
 * Kommission and Sitzplan. Everything comes from the props, nothing from the
 * workspace, so the public pages can use it too. Plain colours: Ja is green
 * and Nein red, as nobody said which side is «ours».
 */
const props = defineProps<{
    members: ResultMember[];
    committees: { id: number; name: string; title: string }[];
    seatMap: SeatMap | null;
}>();
const emit = defineEmits<{ open: [id: number] }>();

type View = 'list' | 'groups' | 'cantons' | 'committees' | 'hemicycle';
const VIEWS: View[] = ['list', 'groups', 'cantons', 'committees', 'hemicycle'];
const KEY = 'votometer.resultView';
const stored = (() => {
    try {
        return localStorage.getItem(KEY) as View | null;
    } catch {
        return null;
    }
})();
const view = ref<View>(stored && VIEWS.includes(stored) ? stored : 'list');
watch(view, (v) => {
    try {
        localStorage.setItem(KEY, v);
    } catch {
        // Private mode: not remembered.
    }
});

const byId = computed(() => new Map(props.members.map((m) => [m.id, m])));
const stanceOf = (id: number): Stance => {
    const member = byId.value.get(id);
    return member ? decisionStance(member.decision) : 'unknown';
};
const labelOf = (id: number) => {
    const member = byId.value.get(id);
    return member ? t(`results.decisions.${member.decision}`) : '';
};
const style = (member: ResultMember) =>
    stanceStyle(decisionStance(member.decision), 'yes');

// --- Search: filters the lists, dims the seating chart ------------------------
const search = ref('');
const shown = computed(() => {
    const words = search.value.toLowerCase().split(/\s+/).filter(Boolean);
    return props.members.filter((m) => {
        const text =
            `${m.name} ${m.canton ?? ''} ${m.parlGroup?.abbreviation ?? ''} ${m.party ?? ''} ${labelOf(m.id)}`.toLowerCase();
        return words.every((word) => text.includes(word));
    });
});
const visible = computed(() => new Set(shown.value.map((m) => m.id)));

// --- Columns ------------------------------------------------------------------
const byLastName = (a: ResultMember, b: ResultMember) =>
    a.lastName.localeCompare(b.lastName, 'de-CH') ||
    a.firstName.localeCompare(b.firstName, 'de-CH');
const columns = (
    key: (m: ResultMember) => string,
    describe: (m: ResultMember) => Partial<Group> = () => ({}),
) => {
    const map = new Map<string, ResultMember[]>();
    for (const m of shown.value)
        map.set(key(m), [...(map.get(key(m)) ?? []), m]);
    return [...map.entries()].map(([k, ms]) => ({
        key: k,
        title: k,
        ...describe(ms[0]),
        members: ms.sort(byLastName),
    }));
};
const groupColumns = computed<Group[]>(() =>
    columns(
        (m) => m.parlGroup?.abbreviation ?? '–',
        (m) => ({
            title: m.parlGroup?.abbreviation ?? '–',
            subtitle: m.parlGroup?.name,
            color: m.parlGroup?.color,
        }),
    ).sort((a, b) => b.members.length - a.members.length),
);
const cantonColumns = computed<Group[]>(() =>
    columns((m) => m.canton ?? '–').sort((a, b) => a.key.localeCompare(b.key)),
);
// A member sits in several committees, so appears in several columns.
const committeeColumns = computed<Group[]>(() => {
    const listed = new Set(props.committees.map((c) => c.id));
    const groups: Group[] = props.committees.map((c) => ({
        key: String(c.id),
        title: c.name,
        subtitle: c.title !== c.name ? c.title : undefined,
        members: shown.value
            .filter((m) => m.committees.includes(c.id))
            .sort(byLastName),
    }));
    const without = shown.value.filter(
        (m) => !m.committees.some((id) => listed.has(id)),
    );
    return [
        ...groups.filter((g) => g.members.length > 0),
        ...(without.length
            ? [
                  {
                      key: 'none',
                      title: t('results.show.noCommittee'),
                      members: without.sort(byLastName),
                  },
              ]
            : []),
    ];
});

const about = (member: ResultMember) =>
    [member.parlGroup?.abbreviation, member.canton].filter(Boolean).join(' · ');
const none = new Set<number>();
const noAssessment = () => undefined;
const open = (id: number) => emit('open', id);
</script>

<template>
    <div class="space-y-3">
        <nav
            class="flex flex-wrap gap-1 rounded-lg bg-muted p-1"
            :aria-label="$t('tally.views.label')"
        >
            <button
                v-for="v in VIEWS"
                :key="v"
                type="button"
                class="rounded-md px-3 py-1.5 text-sm"
                :class="
                    view === v
                        ? 'bg-background shadow-xs'
                        : 'text-muted-foreground hover:text-foreground'
                "
                :aria-pressed="view === v"
                :data-test="`result-view-${v}`"
                @click="view = v"
            >
                {{ $t(`tally.views.${v}`) }}
            </button>
        </nav>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <Input
                v-model="search"
                type="search"
                class="w-full sm:w-64"
                :placeholder="$t('results.search')"
                :aria-label="$t('results.search')"
            />
            <p class="text-xs text-muted-foreground">
                {{ $t('results.show.seatsOnDay') }}
            </p>
        </div>

        <template v-if="view === 'list'">
            <ul
                v-if="shown.length"
                class="grid rounded-lg border text-sm sm:grid-cols-2"
                data-test="decisions"
            >
                <li
                    v-for="member in [...shown].sort(byLastName)"
                    :key="member.id"
                    class="flex items-center justify-between gap-3 border-b p-2"
                >
                    <button
                        type="button"
                        class="min-w-0 text-left hover:underline"
                        @click="open(member.id)"
                    >
                        {{ member.lastName }} {{ member.firstName }}
                        <span class="text-xs text-muted-foreground">{{
                            about(member)
                        }}</span>
                    </button>
                    <span
                        class="shrink-0 rounded-full px-2 py-0.5 text-xs font-medium"
                        :class="style(member).chip"
                        >{{ labelOf(member.id) }}</span
                    >
                </li>
            </ul>
            <p v-else class="text-sm text-muted-foreground" role="status">
                {{ $t('results.noRows') }}
            </p>
        </template>
        <HemicycleView
            v-else-if="view === 'hemicycle'"
            :seat-map="seatMap"
            :members="members"
            :visible="visible"
            :stance-of="stanceOf"
            :assessment-of="noAssessment"
            :selected="none"
            our-position="yes"
            :can-assess="false"
            :label-of="labelOf"
            @cycle="open"
            @open="open"
        />
        <GroupedView
            v-else
            :groups="
                view === 'groups'
                    ? groupColumns
                    : view === 'cantons'
                      ? cantonColumns
                      : committeeColumns
            "
            :stance-of="stanceOf"
            :assessment-of="noAssessment"
            :selected="none"
            our-position="yes"
            :can-assess="false"
            :label-of="labelOf"
            :columns="
                view === 'cantons'
                    ? 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 xl:grid-cols-6'
                    : undefined
            "
            plain
            @cycle="open"
            @open="open"
        />
    </div>
</template>

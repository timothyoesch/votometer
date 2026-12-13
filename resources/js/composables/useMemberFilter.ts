import { computed, reactive } from 'vue';
import type { Stance } from '@/lib/tally';
import type { Member } from '@/types';

export type MemberFilter = {
    q: string;
    parlGroup: string;
    party: string;
    canton: string;
    committee: string;
    language: string;
    gender: string;
    stance: '' | Stance;
};

/**
 * Filters for all views and for selection by filter (PLAN.md §6.2).
 */
export function useMemberFilter(
    members: () => Member[],
    stanceOf: (id: number) => Stance,
) {
    const filter = reactive<MemberFilter>({
        q: '',
        parlGroup: '',
        party: '',
        canton: '',
        committee: '',
        language: '',
        gender: '',
        stance: '',
    });

    const active = computed(() => Object.values(filter).some((v) => v !== ''));

    const filtered = computed(() => {
        const q = filter.q.trim().toLowerCase();

        return members().filter(
            (m) =>
                (q === '' ||
                    m.name.toLowerCase().includes(q) ||
                    (m.canton ?? '').toLowerCase() === q) &&
                (filter.parlGroup === '' ||
                    String(m.parlGroup?.id ?? '') === filter.parlGroup) &&
                (filter.party === '' || m.party === filter.party) &&
                (filter.canton === '' || m.canton === filter.canton) &&
                (filter.committee === '' ||
                    m.committees.includes(Number(filter.committee))) &&
                (filter.language === '' ||
                    (filter.language === '-'
                        ? m.language === null
                        : m.language === filter.language)) &&
                (filter.gender === '' || m.gender === filter.gender) &&
                (filter.stance === '' || stanceOf(m.id) === filter.stance),
        );
    });

    const reset = () =>
        Object.assign(filter, {
            q: '',
            parlGroup: '',
            party: '',
            canton: '',
            committee: '',
            language: '',
            gender: '',
            stance: '',
        });

    return { filter, filtered, active, reset };
}

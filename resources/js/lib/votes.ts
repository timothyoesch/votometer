import type { VoteItem } from '@/types';

/** Status filter of the Entscheide of an affair (D-101). */
export type VoteFilter = 'all' | 'open' | 'decided' | 'withdrawn';

export const voteFilters: readonly VoteFilter[] = [
    'all',
    'open',
    'decided',
    'withdrawn',
];

export const voteMatches: Record<
    VoteFilter,
    (vote: Pick<VoteItem, 'status'>) => boolean
> = {
    all: () => true,
    open: (v) => v.status === 'geplant' || v.status === 'eingereicht',
    decided: (v) => v.status === 'entschieden',
    withdrawn: (v) => v.status === 'zurueckgezogen',
};

/**
 * The filters worth offering, with their counts: «all», plus every
 * filter that finds something. Fewer than three means there is nothing
 * to choose between.
 */
export function voteFilterCounts(
    votes: readonly Pick<VoteItem, 'status'>[],
): { value: VoteFilter; count: number }[] {
    return voteFilters
        .map((value) => ({
            value,
            count: votes.filter(voteMatches[value]).length,
        }))
        .filter((o) => o.value === 'all' || o.count > 0);
}

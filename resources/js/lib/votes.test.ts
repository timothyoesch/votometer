import { describe, expect, it } from 'vite-plus/test';
import type { VoteStatus } from '@/types';
import { voteFilterCounts, voteMatches } from './votes';

const votes = (...statuses: VoteStatus[]) =>
    statuses.map((status) => ({ status }));

describe('the status filter of the Entscheide', () => {
    it('counts planned and submitted ones as open', () => {
        expect(voteMatches.open({ status: 'geplant' })).toBe(true);
        expect(voteMatches.open({ status: 'eingereicht' })).toBe(true);
        expect(voteMatches.open({ status: 'entschieden' })).toBe(false);
        expect(voteMatches.withdrawn({ status: 'zurueckgezogen' })).toBe(true);
        expect(voteMatches.decided({ status: 'zurueckgezogen' })).toBe(false);
    });

    it('only offers filters that find something', () => {
        expect(
            voteFilterCounts(votes('geplant', 'eingereicht', 'zurueckgezogen')),
        ).toEqual([
            { value: 'all', count: 3 },
            { value: 'open', count: 2 },
            { value: 'withdrawn', count: 1 },
        ]);
        // All open: nothing to choose between.
        expect(voteFilterCounts(votes('geplant', 'geplant'))).toHaveLength(2);
        expect(voteFilterCounts([])).toEqual([{ value: 'all', count: 0 }]);
    });
});

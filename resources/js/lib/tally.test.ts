import { describe, expect, it } from 'vite-plus/test';
import vectors from '../../../tests/Fixtures/tally/vectors.json';
import { calculateTally, narrowLimit, tallyForMembers } from './tally';
import type { MajorityRule, OurPosition, Stance } from './tally';

type Vector = {
    name: string;
    input: {
        counts: Partial<Record<Stance, number>>;
        president: Stance | null;
        size: number;
        rule: MajorityRule;
        our_position: OurPosition;
    };
    expect: Record<string, unknown>;
};

// The same vectors run in Pest against app/Tally/TallyCalculator.php.
describe('tally vectors', () => {
    for (const vector of vectors as Vector[]) {
        it(vector.name, () => {
            const { counts, president, size, rule, our_position } =
                vector.input;
            const result = calculateTally(
                counts,
                president,
                size,
                rule,
                our_position,
            );

            expect(result).toMatchObject(vector.expect);
        });
    }
});

describe('tallyForMembers', () => {
    it('keeps the president apart under the simple rule only', () => {
        const members = [
            { stance: 'yes' as const },
            { stance: 'yes' as const },
            { stance: 'no' as const },
            { stance: 'unknown' as const, isPresident: true },
        ];

        const simple = tallyForMembers(members, 4, 'simple', 'yes');
        const absolute = tallyForMembers(members, 4, 'absolute_members', 'yes');

        expect(simple.counts.unknown).toBe(0);
        expect(simple.president).toEqual({ stance: 'unknown' });
        expect(simple.members).toBe(4);
        expect(absolute.counts.unknown).toBe(1);
        expect(absolute.president).toBeNull();
        expect(absolute.expected.result).toBe('rejected');
    });

    it('uses 5 votes as «knapp» in the NR and 2 in the SR', () => {
        expect(narrowLimit(200)).toBe(5);
        expect(narrowLimit(46)).toBe(2);
    });
});

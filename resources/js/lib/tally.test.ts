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
        chair_votes?: boolean;
    };
    expect: Record<string, unknown>;
};

// The same vectors run in Pest against app/Tally/TallyCalculator.php.
describe('tally vectors', () => {
    for (const vector of vectors as Vector[]) {
        it(vector.name, () => {
            const { counts, president, size, rule, our_position, chair_votes } =
                vector.input;
            const result = calculateTally(
                counts,
                president,
                size,
                rule,
                our_position,
                false,
                chair_votes ?? false,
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

    it('counts a voting chair with the members, who breaks a tie (D-106)', () => {
        const tally = tallyForMembers(
            [
                { stance: 'yes' },
                { stance: 'no' },
                { stance: 'no' },
                { stance: 'yes', isPresident: true },
            ],
            4,
            'simple',
            'yes',
            true,
        );

        expect(tally.members).toBe(4);
        expect(tally.chair_votes).toBe(true);
        expect(tally.counts.yes).toBe(2);
        expect(tally.expected).toMatchObject({
            yes: 2,
            no: 2,
            result: 'accepted',
            by_president: true,
        });
    });

    it('uses 5 votes as «knapp» in the NR and 2 in the SR', () => {
        expect(narrowLimit(200)).toBe(5);
        expect(narrowLimit(46)).toBe(2);
    });
});

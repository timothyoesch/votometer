/**
 * The vote count, mirrored from app/Tally/TallyCalculator.php (the server is
 * the source of truth). Both run the shared vectors in tests/Fixtures/tally/.
 * Rules: docs/tally.md.
 */

export const STANCES = [
    'yes',
    'lean_yes',
    'abstain',
    'lean_no',
    'no',
    'absent',
    'unknown',
] as const;
export type Stance = (typeof STANCES)[number];
export type MajorityRule = 'simple' | 'absolute_members';
export type OurPosition = 'yes' | 'no';
export type Counts = Record<Stance, number>;

export type Outcome = {
    yes: number;
    no: number;
    result: 'accepted' | 'rejected' | 'tie';
    by_president: boolean;
    for_us: boolean | null;
    margin: number;
    narrow: boolean;
};

export type Tally = {
    rule: MajorityRule;
    our_position: OurPosition;
    /** A Kommission: the chair votes and breaks a tie (D-106). */
    chair_votes: boolean;
    size: number;
    members: number;
    vacant: number;
    threshold: number | null;
    counts: Counts;
    president: { stance: Stance } | null;
    headline: {
        yes: number;
        no: number;
        abstain: number;
        open: number;
        absent: number;
    };
    expected: Outcome;
    firm: Outcome;
    best: Outcome;
    worst: Outcome;
};

/** «knapp»: within 2.5 % of the council, at least 2 votes (NR 5, SR 2). */
export const narrowLimit = (size: number): number =>
    Math.max(2, Math.round(size * 0.025));

function outcome(
    yes: number,
    no: number,
    president: Stance | null,
    firmPresident: boolean,
    size: number,
    rule: MajorityRule,
    ourPosition: OurPosition,
): Outcome {
    let result: Outcome['result'];
    let byPresident = false;
    let margin: number;

    if (rule === 'absolute_members') {
        const threshold = Math.floor(size / 2) + 1;
        result = yes >= threshold ? 'accepted' : 'rejected';
        margin =
            ourPosition === 'yes'
                ? yes >= threshold
                    ? yes - threshold + 1
                    : -(threshold - yes)
                : yes < threshold
                  ? threshold - yes
                  : -(yes - threshold + 1);
    } else {
        if (yes !== no) {
            result = yes > no ? 'accepted' : 'rejected';
        } else {
            // Tie: the president decides (D-016); leaning counts only for the expected outcome.
            let decides: 'accepted' | 'rejected' | null = null;
            if (president === 'yes') decides = 'accepted';
            else if (president === 'no') decides = 'rejected';
            else if (president === 'lean_yes' && !firmPresident)
                decides = 'accepted';
            else if (president === 'lean_no' && !firmPresident)
                decides = 'rejected';
            result = decides ?? 'tie';
            byPresident = decides !== null;
        }

        const ours = ourPosition === 'yes' ? yes : no;
        const theirs = ourPosition === 'yes' ? no : yes;
        margin = ours > theirs ? ours - theirs : -(theirs - ours + 1);
    }

    const forUs =
        result === 'tie'
            ? null
            : (result === 'accepted') === (ourPosition === 'yes');

    return {
        yes,
        no,
        result,
        by_president: byPresident,
        for_us: forUs,
        margin,
        narrow: Math.abs(margin) <= narrowLimit(size),
    };
}

export function calculateTally(
    partialCounts: Partial<Counts>,
    president: Stance | null,
    size: number,
    rule: MajorityRule,
    ourPosition: OurPosition,
    presidentOnRoster = false,
    chairVotes = false,
): Tally {
    const counts = Object.fromEntries(
        STANCES.map((s) => [s, partialCounts[s] ?? 0]),
    ) as Counts;
    const c = (s: Stance) => counts[s];
    const hasPresident = presidentOnRoster || president !== null;
    // A voting chair is in the counts already (D-106).
    const apart = !chairVotes && hasPresident;
    const members = STANCES.reduce((sum, s) => sum + c(s), 0) + (apart ? 1 : 0);
    const threshold =
        rule === 'absolute_members' ? Math.floor(size / 2) + 1 : null;

    const open = c('lean_yes') + c('lean_no') + c('unknown');
    const usYes = ourPosition === 'yes';
    const favourable: Stance = usYes ? 'yes' : 'no';
    const unfavourable: Stance = usYes ? 'no' : 'yes';
    const undecided =
        president === null || !(president === 'yes' || president === 'no');

    return {
        rule,
        our_position: ourPosition,
        chair_votes: chairVotes,
        size,
        members,
        vacant: Math.max(0, size - members),
        threshold,
        counts,
        president:
            rule === 'simple' && hasPresident
                ? { stance: president ?? 'unknown' }
                : null,
        headline: {
            yes: c('yes') + c('lean_yes'),
            no: c('no') + c('lean_no'),
            abstain: c('abstain'),
            open: c('unknown'),
            absent: c('absent'),
        },
        expected: outcome(
            c('yes') + c('lean_yes'),
            c('no') + c('lean_no'),
            president,
            false,
            size,
            rule,
            ourPosition,
        ),
        firm: outcome(
            c('yes'),
            c('no'),
            president,
            true,
            size,
            rule,
            ourPosition,
        ),
        best: outcome(
            c('yes') + (usYes ? open : 0),
            c('no') + (usYes ? 0 : open),
            undecided && president !== null ? favourable : president,
            true,
            size,
            rule,
            ourPosition,
        ),
        worst: outcome(
            c('yes') + (usYes ? 0 : open),
            c('no') + (usYes ? open : 0),
            undecided && president !== null ? unfavourable : president,
            true,
            size,
            rule,
            ourPosition,
        ),
    };
}

export type TallyMember = { stance: Stance; isPresident?: boolean };

export function tallyForMembers(
    members: TallyMember[],
    size: number,
    rule: MajorityRule,
    ourPosition: OurPosition,
    chairVotes = false,
): Tally {
    const counts = Object.fromEntries(STANCES.map((s) => [s, 0])) as Counts;
    let president: Stance | null = null;

    for (const member of members) {
        if (member.isPresident && rule === 'simple') {
            president = member.stance;
            if (!chairVotes) continue;
        }
        counts[member.stance]++;
    }

    return calculateTally(
        counts,
        president,
        size,
        rule,
        ourPosition,
        president !== null,
        chairVotes,
    );
}

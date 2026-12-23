<?php

namespace App\Tally;

use App\Enums\MajorityRule;
use App\Enums\OurPosition;
use App\Enums\Stance;
use App\Models\Parliament\CouncilMembership;
use App\Models\Vote;
use Illuminate\Support\Collection;

/**
 * The vote count (PLAN.md §6.1, D-016). Pure and deterministic; mirrored in
 * resources/js/lib/tally.ts. Both are tested against the shared vectors in
 * tests/Fixtures/tally/, so server and browser always agree. Rules: docs/tally.md.
 */
class TallyCalculator
{
    /**
     * @param  iterable<array{stance: Stance|string, is_president?: bool}>  $members  Members on the roster (off-roster rows left out).
     * @param  bool  $chairVotes  a Kommission: the chair votes and breaks a tie (D-106)
     * @return array<string, mixed>
     */
    public function forMembers(iterable $members, int $size, MajorityRule $rule, OurPosition $ourPosition, bool $chairVotes = false): array
    {
        $counts = array_fill_keys(array_map(fn (Stance $s) => $s->value, Stance::cases()), 0);
        $president = null;

        foreach ($members as $member) {
            $stance = $member['stance'] instanceof Stance ? $member['stance'] : Stance::from($member['stance']);

            if (($member['is_president'] ?? false) && $rule === MajorityRule::Simple) {
                $president = $stance;

                if (! $chairVotes) {
                    continue;
                }
            }

            $counts[$stance->value]++;
        }

        return $this->calculate($counts, $president, $size, $rule, $ourPosition, presidentOnRoster: $president !== null, chairVotes: $chairVotes);
    }

    /**
     * The count of a vote for the members on its roster; whoever has no
     * stance is open.
     *
     * @param  Collection<int, Stance>  $stances  by person
     * @return array<string, mixed>
     */
    public function forRoster(Vote $vote, VoteRoster $roster, Collection $stances): array
    {
        return $this->forMembers(
            $roster->members->map(fn (CouncilMembership $m) => [
                'stance' => $stances[$m->person_id] ?? Stance::Unknown,
                'is_president' => $roster->presidingId === $m->person_id,
            ]),
            $roster->size,
            $vote->majority_rule,
            $vote->our_position,
            $roster->chairVotes,
        );
    }

    /**
     * @param  array<string, int>  $counts  Stance value => number of members (president excluded under the simple rule, unless the chair votes).
     * @param  bool  $chairVotes  a Kommission: the presiding member is in $counts and $president only breaks a tie (D-106)
     * @return array<string, mixed>
     */
    public function calculate(
        array $counts,
        ?Stance $president,
        int $size,
        MajorityRule $rule,
        OurPosition $ourPosition,
        bool $presidentOnRoster = false,
        bool $chairVotes = false,
    ): array {
        $c = fn (Stance $s): int => (int) ($counts[$s->value] ?? 0);
        $apart = ! $chairVotes && ($presidentOnRoster || $president !== null);
        $members = array_sum(array_map(fn (Stance $s) => $c($s), Stance::cases())) + ($apart ? 1 : 0);
        $threshold = $rule === MajorityRule::AbsoluteMembers ? intdiv($size, 2) + 1 : null;

        $leanYes = $c(Stance::LeanYes);
        $leanNo = $c(Stance::LeanNo);
        $unknown = $c(Stance::Unknown);
        $open = $leanYes + $leanNo + $unknown;
        $usYes = $ourPosition === OurPosition::Yes;

        $expected = $this->outcome($c(Stance::Yes) + $leanYes, $c(Stance::No) + $leanNo, $president, false, $size, $rule, $ourPosition);
        $firm = $this->outcome($c(Stance::Yes), $c(Stance::No), $president, true, $size, $rule, $ourPosition);

        // Best/worst case: all leaning and open members (and an undecided president) to us / against us.
        $bestYes = $c(Stance::Yes) + ($usYes ? $open : 0);
        $bestNo = $c(Stance::No) + ($usYes ? 0 : $open);
        $worstYes = $c(Stance::Yes) + ($usYes ? 0 : $open);
        $worstNo = $c(Stance::No) + ($usYes ? $open : 0);
        $favourable = $usYes ? Stance::Yes : Stance::No;
        $unfavourable = $usYes ? Stance::No : Stance::Yes;
        $undecided = $president === null || ! in_array($president, [Stance::Yes, Stance::No], true);

        return [
            'rule' => $rule->value,
            'our_position' => $ourPosition->value,
            'chair_votes' => $chairVotes,
            'size' => $size,
            'members' => $members,
            'vacant' => max(0, $size - $members),
            'threshold' => $threshold,
            'counts' => array_map(fn (Stance $s) => $c($s), array_combine(array_map(fn (Stance $s) => $s->value, Stance::cases()), Stance::cases())),
            'president' => $rule === MajorityRule::Simple && ($presidentOnRoster || $president !== null)
                ? ['stance' => ($president ?? Stance::Unknown)->value]
                : null,
            'headline' => [
                'yes' => $c(Stance::Yes) + $leanYes,
                'no' => $c(Stance::No) + $leanNo,
                'abstain' => $c(Stance::Abstain),
                'open' => $unknown,
                'absent' => $c(Stance::Absent),
            ],
            'expected' => $expected,
            'firm' => $firm,
            'best' => $this->outcome($bestYes, $bestNo, $undecided && $president !== null ? $favourable : $president, true, $size, $rule, $ourPosition),
            'worst' => $this->outcome($worstYes, $worstNo, $undecided && $president !== null ? $unfavourable : $president, true, $size, $rule, $ourPosition),
        ];
    }

    /**
     * @return array{yes: int, no: int, result: string, by_president: bool, for_us: bool|null, margin: int, narrow: bool}
     */
    private function outcome(int $yes, int $no, ?Stance $president, bool $firmPresident, int $size, MajorityRule $rule, OurPosition $ourPosition): array
    {
        $byPresident = false;

        if ($rule === MajorityRule::AbsoluteMembers) {
            $threshold = intdiv($size, 2) + 1;
            $result = $yes >= $threshold ? 'accepted' : 'rejected';
            // Votes until the result flips (positive) or still needed (negative).
            $margin = $ourPosition === OurPosition::Yes
                ? ($yes >= $threshold ? $yes - $threshold + 1 : -($threshold - $yes))
                : ($yes < $threshold ? $threshold - $yes : -($yes - $threshold + 1));
        } else {
            if ($yes !== $no) {
                $result = $yes > $no ? 'accepted' : 'rejected';
            } else {
                // Tie: the president decides (D-016); leaning counts only for the expected outcome.
                $decides = match ($president) {
                    Stance::Yes => 'accepted',
                    Stance::No => 'rejected',
                    Stance::LeanYes => $firmPresident ? null : 'accepted',
                    Stance::LeanNo => $firmPresident ? null : 'rejected',
                    default => null,
                };
                $result = $decides ?? 'tie';
                $byPresident = $decides !== null;
            }

            $ours = $ourPosition === OurPosition::Yes ? $yes : $no;
            $theirs = $ourPosition === OurPosition::Yes ? $no : $yes;
            $margin = $ours > $theirs ? $ours - $theirs : -($theirs - $ours + 1);
        }

        $forUs = $result === 'tie' ? null : ($result === 'accepted') === ($ourPosition === OurPosition::Yes);

        return [
            'yes' => $yes,
            'no' => $no,
            'result' => $result,
            'by_president' => $byPresident,
            'for_us' => $forUs,
            'margin' => $margin,
            'narrow' => abs($margin) <= self::narrowLimit($size),
        ];
    }

    /**
     * «knapp»: within 2.5 % of the council, at least 2 votes (NR 5, SR 2).
     */
    public static function narrowLimit(int $size): int
    {
        return max(2, (int) round($size * 0.025));
    }
}

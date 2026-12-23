<?php

namespace App\Tally;

use App\Enums\Council;
use App\Models\Parliament\Committee;
use App\Models\Parliament\CommitteeMembership;
use App\Models\Parliament\CouncilMembership;
use App\Models\Vote;
use App\Models\VoteSubstitution;
use App\Parliament\Roster;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Builds the roster of an Entscheid (D-106). For a Kommission: its members on
 * the roster day (standing substitutes, function 12, are not members), with
 * the substitutes of this Entscheid in place of those they stand in for.
 *
 * Substitution rules (GRN Art. 18, GRS Art. 14): one member stands in for
 * another for a sitting; never in the GPK, a PUK or their Subkommissionen.
 * In a Subkommission only by another member of its Kommission, except in the
 * Finanzkommission of the Nationalrat.
 */
class VoteRosters
{
    public const int FUNCTION_VICE = 6;

    public const int FUNCTION_STANDING_SUBSTITUTE = 12;

    public function __construct(private readonly Roster $roster) {}

    public function for(Vote $vote): VoteRoster
    {
        if (! $vote->isCommitteeDecided()) {
            return new VoteRoster(
                $this->roster->members($vote->council, $vote->roster_date),
                $vote->council->size(),
                $this->roster->president($vote->council, $vote->roster_date)?->person_id,
            );
        }

        $memberships = $this->memberships((int) $vote->committee_id, $vote);
        $regular = $memberships->pluck('person_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        /** @var array<int, int> $standIns absent member => substitute */
        $standIns = VoteSubstitution::query()->where('vote_id', $vote->id)
            ->whereIn('person_id', $regular)
            ->pluck('substitute_person_id', 'person_id')->map(fn ($id) => (int) $id)->all();

        $ids = array_flip([...array_diff($regular, array_keys($standIns)), ...array_values($standIns)]);
        $members = $this->councilMembers($vote)->filter(fn (CouncilMembership $m) => isset($ids[$m->person_id]))->values();

        return new VoteRoster(
            $members,
            count($regular),
            $this->presiding($vote, $memberships, $ids),
            chairVotes: true,
            substitutes: array_flip($standIns),
        );
    }

    /**
     * Who may stand in for a member of this Kommission (empty: nobody).
     *
     * @return Collection<int, CouncilMembership>
     */
    public function substituteCandidates(Vote $vote): Collection
    {
        $committee = $vote->committee;

        if ($committee === null || ! self::allowsSubstitutes($committee)) {
            return new Collection;
        }

        $taken = [...$this->memberships($committee->id, $vote)->pluck('person_id')->all(),
            ...VoteSubstitution::query()->where('vote_id', $vote->id)->pluck('substitute_person_id')->all()];
        $council = $this->councilMembers($vote)->reject(fn (CouncilMembership $m) => in_array($m->person_id, $taken));

        $main = $committee->mainCommittee;
        if ($main === null || ($main->council === Council::NR && self::isFinance($main))) {
            return $council->values();
        }

        // A Subkommission: only from its Kommission (GRN Art. 18 Abs. 3bis, GRS Art. 14 Abs. 5).
        $pool = array_flip($this->memberships($main->id, $vote)->pluck('person_id')->all());

        return $council->filter(fn (CouncilMembership $m) => isset($pool[$m->person_id]))->values();
    }

    /**
     * GRN Art. 18 Abs. 4, GRS Art. 14 Abs. 4: not in the GPK, a PUK, or their
     * Subkommissionen.
     */
    public static function allowsSubstitutes(Committee $committee): bool
    {
        foreach ([$committee, $committee->mainCommittee] as $body) {
            if ($body !== null && preg_match('/^(GPK|PUK)\b/', (string) $body->abbreviation) === 1) {
                return false;
            }
        }

        return true;
    }

    private static function isFinance(Committee $committee): bool
    {
        return preg_match('/^FK\b/', (string) $committee->abbreviation) === 1;
    }

    /**
     * @return EloquentCollection<int, CommitteeMembership>
     */
    public function memberships(int $committeeId, Vote $vote): EloquentCollection
    {
        return CommitteeMembership::query()
            ->where('committee_id', $committeeId)
            ->activeOn($vote->roster_date)
            ->where(fn ($q) => $q->whereNull('function_code')->orWhere('function_code', '!=', self::FUNCTION_STANDING_SUBSTITUTE))
            ->get();
    }

    /**
     * @return EloquentCollection<int, CouncilMembership>
     */
    private function councilMembers(Vote $vote): EloquentCollection
    {
        return $this->roster->members($vote->council, $vote->roster_date);
    }

    /**
     * The member chosen for this Entscheid, else the chair, else the vice
     * chair, as long as they take part themselves (a substitute never presides).
     *
     * @param  EloquentCollection<int, CommitteeMembership>  $memberships
     * @param  array<int, int>  $present
     */
    private function presiding(Vote $vote, EloquentCollection $memberships, array $present): ?int
    {
        if ($vote->presiding_person_id !== null && isset($present[$vote->presiding_person_id])) {
            return $vote->presiding_person_id;
        }

        foreach ([CommitteeMembership::FUNCTION_PRESIDENT, self::FUNCTION_VICE] as $function) {
            $id = $memberships->firstWhere('function_code', $function)?->person_id;
            if ($id !== null && isset($present[$id])) {
                return (int) $id;
            }
        }

        return null;
    }
}

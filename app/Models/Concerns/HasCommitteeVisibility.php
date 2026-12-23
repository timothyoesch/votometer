<?php

namespace App\Models\Concerns;

use App\Models\Assessment;
use App\Models\AssessmentEvent;
use App\Models\Comment;
use App\Models\Scenario;
use App\Models\Scopes\CommitteeScope;
use App\Models\Task;
use App\Models\Vote;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Kommission content (D-103): hidden by `CommitteeScope` from those who may
 * not see it (rule 1), and left out for everyone by `outsideCommittees()`
 * where rule 2 says it never appears (feeds, person page, hints, sources,
 * dashboard).
 *
 * @mixin Model
 */
trait HasCommitteeVisibility
{
    public static function bootHasCommitteeVisibility(): void
    {
        static::addGlobalScope(new CommitteeScope);
    }

    /**
     * Only what no Kommission decides, and nothing written in its context.
     *
     * @param  Builder<static>  $query
     */
    public function scopeOutsideCommittees(Builder $query): void
    {
        $committeeVotes = DB::table('votes as committee_votes')->select('committee_votes.id')->whereNotNull('committee_votes.committee_id');

        match (true) {
            $this instanceof Vote => $query->whereNull($this->qualifyColumn('committee_id')),
            $this instanceof Scenario => $query->whereNotIn($this->qualifyColumn('vote_id'), $committeeVotes),
            $this instanceof Assessment, $this instanceof AssessmentEvent => $query->whereNotIn(
                $this->qualifyColumn('scenario_id'),
                DB::table('scenarios as committee_scenarios')->select('committee_scenarios.id')->whereIn('committee_scenarios.vote_id', $committeeVotes),
            ),
            $this instanceof Comment => $query->where(fn (Builder $q) => $q
                ->whereNull($this->qualifyColumn('context_vote_id'))
                ->orWhereNotIn($this->qualifyColumn('context_vote_id'), $committeeVotes)),
            $this instanceof Task => $query->where(fn (Builder $q) => $q
                ->whereNull($this->qualifyColumn('vote_id'))
                ->orWhereNotIn($this->qualifyColumn('vote_id'), $committeeVotes)),
            default => null,
        };
    }
}

<?php

namespace App\Models\Scopes;

use App\Committees\CommitteeVisibility;
use App\Models\Assessment;
use App\Models\AssessmentEvent;
use App\Models\Comment;
use App\Models\Scenario;
use App\Models\Task;
use App\Models\Vote;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Hides Kommission content the current actor may not see (D-103): the
 * Entscheid itself, its scenarios, their assessments and events, and every
 * comment written in its context. Does nothing outside a web request.
 *
 * @implements Scope<Model>
 */
class CommitteeScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $hidden = app(CommitteeVisibility::class)->hiddenVotes();

        if ($hidden === null) {
            return;
        }

        match (true) {
            $model instanceof Vote => $builder->whereNotIn($model->qualifyColumn('id'), $hidden),
            $model instanceof Scenario => $builder->whereNotIn($model->qualifyColumn('vote_id'), $hidden),
            $model instanceof Assessment, $model instanceof AssessmentEvent => $builder->whereNotIn(
                $model->qualifyColumn('scenario_id'),
                DB::table('scenarios as hidden_scenarios')->select('hidden_scenarios.id')->whereIn('hidden_scenarios.vote_id', $hidden),
            ),
            $model instanceof Comment => $builder->where(fn (Builder $q) => $q
                ->whereNull($model->qualifyColumn('context_vote_id'))
                ->orWhereNotIn($model->qualifyColumn('context_vote_id'), $hidden)),
            $model instanceof Task => $builder->where(fn (Builder $q) => $q
                ->whereNull($model->qualifyColumn('vote_id'))
                ->orWhereNotIn($model->qualifyColumn('vote_id'), $hidden)),
            default => throw new LogicException('CommitteeScope does not know '.$model::class),
        };
    }
}

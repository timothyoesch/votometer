<?php

namespace App\Policies\Concerns;

use App\Committees\CommitteeVisibility;
use App\Contracts\Actor;
use App\Models\Comment;
use App\Models\Scenario;
use App\Models\Scopes\CommitteeScope;
use App\Models\Task;
use App\Models\Vote;

/**
 * Second line of defence behind `CommitteeScope` (D-103): no ability on
 * Kommission content for someone who may not see it, whatever the role.
 */
trait ChecksCommitteeVisibility
{
    public function before(Actor $actor, string $ability, mixed ...$arguments): ?bool
    {
        foreach ($arguments as $argument) {
            $vote = match (true) {
                $argument instanceof Vote => $argument,
                $argument instanceof Scenario => $argument->relationLoaded('vote')
                    ? $argument->vote
                    : self::unscopedVote($argument->vote_id),
                $argument instanceof Comment => $argument->context_vote_id === null ? null : self::unscopedVote($argument->context_vote_id),
                $argument instanceof Task => $argument->vote_id === null ? null : self::unscopedVote($argument->vote_id),
                default => null,
            };

            if ($vote !== null && ! CommitteeVisibility::canSee($actor, $vote)) {
                return false;
            }
        }

        return null;
    }

    private static function unscopedVote(string $id): ?Vote
    {
        return Vote::withTrashed()->withoutGlobalScope(CommitteeScope::class)->find($id);
    }
}

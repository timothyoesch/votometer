<?php

namespace App\Committees;

use App\Contracts\Actor;
use App\Models\Circle;
use App\Models\Comment;
use App\Models\Scenario;
use App\Models\Task;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Who sees Kommission content (rule 1 of the v1.0.0 plan, D-103).
 *
 * A Kommissions-Entscheid (`votes.committee_id`) and everything created in
 * its context are visible only to members of a Kreis of the same workspace
 * that includes the Kommission, with the current Kommissions-Vereinbarung and
 * two-factor login, and only while the workspace has Kommissionsarbeit on.
 * Owners are not exempt; guests never see it.
 *
 * During a web request (`RestrictCommitteeContent`) the global
 * `CommitteeScope` hides it from every query on votes, scenarios,
 * assessments, assessment events and comments. Console and queue code is not
 * restricted: it acts for nobody in particular and must filter itself where
 * it shows something to someone. The policies check `canSee` as well.
 *
 * Rule 2 (never in feeds, the person page, hints, sources, the dashboard,
 * mails, audit details, exports, public pages) is separate: those places
 * exclude Kommission content for everyone, with `Vote::scopeDecidedByCouncil`
 * and `Comment::scopeOutsideCommittees`.
 */
final class CommitteeVisibility
{
    /** Resolves the actor of the current request; null: nobody (a guest or no login). */
    private ?Closure $actor = null;

    private bool $restricted = false;

    /** @var array<string, Builder> The subquery per actor, for one request. */
    private array $cache = [];

    public function restrictTo(Closure $actor): void
    {
        $this->restricted = true;
        $this->actor = $actor;
        $this->cache = [];
    }

    public function lift(): void
    {
        $this->restricted = false;
        $this->actor = null;
        $this->cache = [];
    }

    public function isRestricted(): bool
    {
        return $this->restricted;
    }

    /**
     * IDs of the votes the current actor may not see, as a subquery; null
     * outside a web request.
     */
    public function hiddenVotes(): ?Builder
    {
        if (! $this->restricted) {
            return null;
        }

        $actor = $this->actor === null ? null : ($this->actor)();
        $actor = $actor instanceof Actor ? $actor : null;
        $key = $actor === null ? '-' : $actor->actorType().':'.$actor->actorKey();

        return clone ($this->cache[$key] ??= self::hiddenVotesFor($actor));
    }

    /**
     * Kommissions-Entscheide that are not in one of the actor's Kreise.
     */
    public static function hiddenVotesFor(?Actor $actor): Builder
    {
        $query = DB::table('votes as hidden_votes')->select('hidden_votes.id')->whereNotNull('hidden_votes.committee_id');

        if (! $actor instanceof User || ! $actor->hasCommitteeAccess()) {
            return $query;
        }

        return $query->whereNotExists(fn (Builder $q) => $q->selectRaw('1')
            ->from('circle_committee')
            ->join('circles', 'circles.id', '=', 'circle_committee.circle_id')
            ->join('circle_user', 'circle_user.circle_id', '=', 'circles.id')
            ->join('workspaces', 'workspaces.id', '=', 'circles.workspace_id')
            ->where('circle_user.user_id', $actor->id)
            ->where('workspaces.committee_work', true)
            ->whereColumn('circles.workspace_id', 'hidden_votes.workspace_id')
            ->whereColumn('circle_committee.committee_id', 'hidden_votes.committee_id'));
    }

    /**
     * For policies and channels: independent of the request's scope.
     */
    public static function canSee(?Actor $actor, Vote $vote): bool
    {
        if ($vote->committee_id === null) {
            return true;
        }

        return ! self::hiddenVotesFor($actor)->where('hidden_votes.id', $vote->id)->exists();
    }

    /**
     * Kommissionen the user may create Entscheide for in the workspace:
     * those of their Kreise, if they have access and the setting is on.
     *
     * @return list<int>
     */
    public static function committeeIdsFor(User $user, Workspace $workspace): array
    {
        if (! $workspace->committee_work || ! $user->hasCommitteeAccess()) {
            return [];
        }

        return array_values(DB::table('circle_committee')
            ->join('circle_user', 'circle_user.circle_id', '=', 'circle_committee.circle_id')
            ->join('circles', 'circles.id', '=', 'circle_committee.circle_id')
            ->where('circles.workspace_id', $workspace->id)
            ->where('circle_user.user_id', $user->id)
            ->distinct()
            ->pluck('circle_committee.committee_id')
            ->map(fn ($id) => (int) $id)
            ->all());
    }

    /**
     * Names of the Kreise that see a Kommissions-Entscheid, for the lock badge.
     *
     * @return list<string>
     */
    public static function circleNames(Vote $vote): array
    {
        if ($vote->committee_id === null) {
            return [];
        }

        return array_values(Circle::query()->withoutGlobalScopes()
            ->where('workspace_id', $vote->workspace_id)
            ->whereHas('committees', fn ($q) => $q->whereKey($vote->committee_id))
            ->orderBy('name')
            ->pluck('name')
            ->all());
    }

    /**
     * Whether a record is Kommission content, e.g. for the audit log.
     */
    public static function isCommitteeContent(?Model $model): bool
    {
        return match (true) {
            $model instanceof Vote => $model->committee_id !== null,
            $model instanceof Scenario => Vote::withTrashed()->withoutGlobalScopes()->whereKey($model->vote_id)->whereNotNull('committee_id')->exists(),
            $model instanceof Task => $model->vote_id !== null
                && Vote::withTrashed()->withoutGlobalScopes()->whereKey($model->vote_id)->whereNotNull('committee_id')->exists(),
            $model instanceof Comment => $model->context_vote_id !== null
                && Vote::withTrashed()->withoutGlobalScopes()->whereKey($model->context_vote_id)->whereNotNull('committee_id')->exists(),
            default => false,
        };
    }
}

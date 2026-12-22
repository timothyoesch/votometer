<?php

namespace App\Comments;

use App\Models\Affair;
use App\Models\Comment;
use App\Models\Parliament\Person;
use App\Models\Scenario;
use App\Models\Vote;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which comments a page shows (PLAN.md §4.2, roll-up rule):
 * - affair page: all comments of the affair
 * - vote page: comments on the vote, its scenarios, and on persons, all
 *   within that affair
 * - person page: the person's comments across all affairs of the current
 *   workspace and the general notes about them (D-058), never across
 *   workspaces
 * Deleted comments stay as «gelöscht» only when they have replies.
 */
class CommentFeed
{
    /**
     * @return Builder<Comment>
     */
    public static function forAffair(Affair $affair): Builder
    {
        // The Diskussion never shows Kommission content (rule 2, D-103).
        return self::base()->outsideCommittees()->where('affair_id', $affair->id);
    }

    /**
     * @return Builder<Comment>
     */
    public static function forVote(Vote $vote): Builder
    {
        $scenarioIds = Scenario::withTrashed()->where('vote_id', $vote->id)->pluck('id');

        // Comments about members: those outside Kommissionen, and on a
        // Kommissions-Entscheid those written in its own context (D-103).
        $inContext = function (Builder $q) use ($vote): void {
            /** @var Builder<Comment> $q */
            $q->outsideCommittees();
            if ($vote->isCommitteeDecided()) {
                $q->orWhere('context_vote_id', $vote->id);
            }
        };
        $aboutMembers = fn (Builder $q) => $q->where('commentable_type', 'person')->where($inContext);

        return self::base()
            ->where('affair_id', $vote->affair_id)
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q->where('commentable_type', 'vote')->where('commentable_id', $vote->id))
                ->orWhere(fn (Builder $q) => $q->where('commentable_type', 'scenario')->whereIn('commentable_id', $scenarioIds))
                ->orWhere($aboutMembers));
    }

    /**
     * @return Builder<Comment>
     */
    public static function forPerson(Person $person, string $workspaceId): Builder
    {
        return self::base()->outsideCommittees()
            ->where('workspace_id', $workspaceId)
            ->where('commentable_type', 'person')
            ->where('commentable_id', (string) $person->id);
    }

    /**
     * General notes (no affair, D-058) about the given members, for the
     * member dialog on the vote page.
     *
     * @param  list<int>  $personIds
     * @return Builder<Comment>
     */
    public static function generalNotes(array $personIds, string $workspaceId): Builder
    {
        return self::base()->outsideCommittees()
            ->where('workspace_id', $workspaceId)
            ->whereNull('affair_id')
            ->where('commentable_type', 'person')
            ->whereIn('commentable_id', array_map('strval', $personIds));
    }

    /**
     * @return Builder<Comment>
     */
    private static function base(): Builder
    {
        return Comment::withTrashed()
            ->where(fn (Builder $q) => $q->whereNull('deleted_at')->orWhereHas('replies'))
            ->with(['author', 'affair:id,title,short_number', 'resultingVote:id,title,council'])
            ->latest('created_at');
    }
}

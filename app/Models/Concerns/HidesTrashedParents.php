<?php

namespace App\Models\Concerns;

use App\Models\Task;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Comments and tasks have no trash of their own: they go with their
 * Geschäft or Entscheid (D-111). Lists outside the Geschäft use
 * `outsideTrash()` so what's in the trash doesn't show up there.
 *
 * @mixin Model
 */
trait HidesTrashedParents
{
    /**
     * @param  Builder<static>  $query
     */
    public function scopeOutsideTrash(Builder $query): void
    {
        $affairs = DB::table('affairs as trashed_affairs')->select('trashed_affairs.id')->whereNotNull('trashed_affairs.deleted_at');
        $votes = DB::table('votes as trashed_votes')->select('trashed_votes.id')->whereNotNull('trashed_votes.deleted_at');
        $vote = $this->qualifyColumn($this instanceof Task ? 'vote_id' : 'context_vote_id');
        $affair = $this->qualifyColumn('affair_id');

        $query->where(fn (Builder $q) => $q->whereNull($affair)->orWhereNotIn($affair, $affairs))
            ->where(fn (Builder $q) => $q->whereNull($vote)->orWhereNotIn($vote, $votes));
    }
}

<?php

namespace App\Support;

use App\Enums\CommentKind;
use App\Models\Comment;
use App\Models\Vote;
use Carbon\CarbonImmutable;

/**
 * The date of the latest contact log per member in a workspace (Phase 12):
 * dates only, never content. Kommission contacts count only within their
 * own Entscheid (D-103).
 */
final class LastContacts
{
    /**
     * @param  list<int>  $personIds
     * @return array<int, CarbonImmutable> person => date
     */
    public static function for(string $workspaceId, array $personIds, ?Vote $within = null): array
    {
        if ($personIds === []) {
            return [];
        }

        return Comment::query()
            ->where('workspace_id', $workspaceId)
            ->where('kind', CommentKind::ContactLog)
            ->where('commentable_type', 'person')
            ->whereIn('commentable_id', array_map('strval', $personIds))
            ->where(fn ($q) => $q->outsideCommittees()
                ->when($within?->isCommitteeDecided(), fn ($q) => $q->orWhere('context_vote_id', $within?->id)))
            ->selectRaw('commentable_id, max(contact_date) as last')
            ->groupBy('commentable_id')
            ->pluck('last', 'commentable_id')
            ->filter()
            ->mapWithKeys(fn ($date, $id) => [(int) $id => CarbonImmutable::parse($date)])
            ->all();
    }
}

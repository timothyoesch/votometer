<?php

namespace App\Http\Presenters;

use App\Contracts\Actor;
use App\Enums\WorkspaceRole;
use App\Models\Comment;
use App\Models\Parliament\Person;
use App\Models\Scenario;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Database\Eloquent\Collection;

/**
 * Comment threads for the pages: top-level comments with their replies,
 * the subject they are about, and what the current user may do.
 */
class CommentPresenter
{
    /**
     * @param  Collection<int, Comment>  $comments  top-level comments and replies, any order
     * @return list<array<string, mixed>>
     */
    public static function threads(Collection $comments, User $viewer, ?WorkspaceRole $role): array
    {
        $labels = self::subjectLabels($comments);
        $byParent = $comments->whereNotNull('parent_id')->groupBy('parent_id');

        $threads = [];
        foreach ($comments->whereNull('parent_id')->sortByDesc('created_at') as $comment) {
            $replies = ($byParent[$comment->id] ?? collect())->sortBy('created_at')->values();

            $threads[] = [
                ...self::comment($comment, $viewer, $role, $labels),
                'replies' => $replies->map(fn (Comment $r) => self::comment($r, $viewer, $role, $labels))->values()->all(),
            ];
        }

        // Replies whose thread isn't part of the feed (e.g. the person page
        // only shows person comments): show them on their own.
        $shown = $comments->whereNull('parent_id')->pluck('id')->flip();
        foreach ($comments->whereNotNull('parent_id') as $reply) {
            if (! $shown->has($reply->parent_id)) {
                $threads[] = [...self::comment($reply, $viewer, $role, $labels), 'replies' => []];
            }
        }

        return $threads;
    }

    /**
     * @param  array<string, string>  $labels
     * @return array<string, mixed>
     */
    private static function comment(Comment $comment, User $viewer, ?WorkspaceRole $role, array $labels): array
    {
        $deleted = $comment->trashed();
        $own = $comment->actorIs('author', $viewer);
        /** @var Actor|null $author */
        $author = $comment->author;

        return [
            'id' => $comment->id,
            'kind' => $comment->kind->value,
            'html' => $deleted ? null : $comment->body_html,
            'json' => $own && ! $deleted ? $comment->body_json : null,
            'author' => $author?->actorName() ?? '?',
            'createdAt' => $comment->created_at?->toIso8601String(),
            'editedAt' => $comment->edited_at?->toIso8601String(),
            'deleted' => $deleted,
            'canEdit' => $own && ! $deleted,
            'canDelete' => ! $deleted && ($own || $role === WorkspaceRole::Owner),
            'subject' => [
                'type' => $comment->commentable_type,
                'id' => $comment->commentable_id,
                'label' => $labels[$comment->commentable_type.':'.$comment->commentable_id] ?? null,
            ],
            'affair' => $comment->affair === null ? null : ['id' => $comment->affair->id, 'title' => $comment->affair->title, 'shortNumber' => $comment->affair->short_number],
            'contact' => $comment->contact_date === null && $comment->contact_channel === null ? null : [
                'date' => $comment->contact_date?->toDateString(),
                'channel' => $comment->contact_channel?->label(),
                'stance' => $comment->resulting_stance?->value,
                'vote' => $comment->resultingVote === null ? null : "{$comment->resultingVote->council->value} – {$comment->resultingVote->title}",
            ],
        ];
    }

    /**
     * Labels of the subjects (vote, scenario, person), loaded in bulk.
     *
     * @param  Collection<int, Comment>  $comments
     * @return array<string, string>
     */
    private static function subjectLabels(Collection $comments): array
    {
        $ids = fn (string $type) => $comments->where('commentable_type', $type)->pluck('commentable_id')->unique()->values()->all();
        $labels = [];

        foreach (Vote::withTrashed()->whereIn('id', $ids('vote'))->get() as $vote) {
            $labels["vote:{$vote->id}"] = "{$vote->council->value} – {$vote->title}";
        }
        foreach (Scenario::withTrashed()->with('vote:id,title,council')->whereIn('id', $ids('scenario'))->get() as $scenario) {
            $labels["scenario:{$scenario->id}"] = "{$scenario->name} ({$scenario->vote->council->value} – {$scenario->vote->title})";
        }
        foreach (Person::query()->whereIn('id', array_map('intval', $ids('person')))->get() as $person) {
            $labels["person:{$person->id}"] = $person->full_name;
        }

        return $labels;
    }
}

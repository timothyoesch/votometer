<?php

namespace App\Notifications\Digest;

use App\Committees\CommitteeVisibility;
use App\Contracts\Actor;
use App\Enums\CommentKind;
use App\Enums\OfficialChangeKind;
use App\Http\Presenters\TaskPresenter;
use App\Models\Affair;
use App\Models\Comment;
use App\Models\NotificationPreference;
use App\Models\Parliament\OfficialChange;
use App\Models\Parliament\Person;
use App\Models\Task;
use App\Notifications\Support\CommentText;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What goes into one user's daily digest for one workspace (D-107). Never
 * Kommission content (D-090 rule 2); contact logs without their text.
 */
class DigestBuilder
{
    public const int LIMIT = 20;

    /** Changes worth a morning note: the status and new results (Phase 11 of the plan). */
    public const array CHANGE_KINDS = [OfficialChangeKind::Status, OfficialChangeKind::Result];

    /**
     * @return array{changes: list<array<string, string|null>>, people: list<array<string, string|null>>, followed: list<array<string, string|null>>, tasks: list<array<string, string|null>>, more: array<string, int>}
     */
    public function build(NotificationPreference $preference, CarbonImmutable $since, CarbonImmutable $until): array
    {
        $workspace = $preference->workspace;
        $user = $preference->user;
        $changes = $people = $followed = $tasks = [];
        /** @var array<string, int> $more */
        $more = [];

        if ($preference->digest_changes) {
            $affairs = Affair::query()->withoutGlobalScopes()->whereNull('deleted_at')
                ->where('workspace_id', $workspace->id)->whereNotNull('official_affair_id')
                ->get(['id', 'title', 'short_number', 'official_affair_id'])->keyBy('official_affair_id');
            $rows = OfficialChange::query()
                ->whereIn('official_affair_id', $affairs->keys())
                ->whereIn('kind', array_map(fn (OfficialChangeKind $k) => $k->value, self::CHANGE_KINDS))
                ->where('detected_at', '>', $since)->where('detected_at', '<=', $until)
                ->orderBy('detected_at')->get();

            $changes = $this->take($rows, 'changes', $more, fn (OfficialChange $change) => [
                'where' => self::affairName($affairs[$change->official_affair_id]),
                'text' => $change->kind->label().': '.$change->summary(),
                'url' => route('workspaces.affairs.show', [$workspace->slug, $affairs[$change->official_affair_id]->id]),
            ]);
        }

        $seen = [];

        if ($preference->digest_people) {
            // Every comment about a member they are Pat*in of, in the whole workspace (D-090).
            $owned = DB::table('affair_member_owners')->where('workspace_id', $workspace->id)->where('user_id', $user->id)
                ->distinct()->pluck('person_id')->map(fn ($id) => (string) $id)->all();
            $comments = $this->comments($preference, $since, $until)
                ->where('commentable_type', 'person')->whereIn('commentable_id', $owned)->get();
            $names = Person::query()->whereIn('id', $comments->pluck('commentable_id')->map(fn ($id) => (int) $id))->get()->keyBy('id');

            $people = $this->take($comments, 'people', $more, fn (Comment $c) => $this->item($c, $names->get((int) $c->commentable_id)?->full_name));
            $seen = $comments->pluck('id')->all();
        }

        if ($preference->digest_followed) {
            $followed = DB::table('affair_followers')->where('workspace_id', $workspace->id)->where('user_id', $user->id)->pluck('affair_id');
            $comments = $this->comments($preference, $since, $until)
                ->whereIn('affair_id', $followed)->whereNotIn('id', $seen)->with('affair')->get();

            $followed = $this->take($comments, 'followed', $more, fn (Comment $c) => $this->item($c, $c->affair === null ? null : self::affairName($c->affair)));
        }

        if ($preference->digest_tasks) {
            // Not new things but a reminder: every open task due by today (D-108).
            $rows = TaskPresenter::ordered(Task::query()->withoutGlobalScopes()->outsideTrash()
                ->where('workspace_id', $workspace->id)->where('assignee_id', $user->id)
                ->whereNull('done_at')->whereNotNull('due_on')->where('due_on', '<=', $until->toDateString()))
                ->get();
            $tasks = $this->take($rows, 'tasks', $more, fn (Task $task) => $this->task($task, $workspace->slug, $until));
        }

        return ['changes' => $changes, 'people' => $people, 'followed' => $followed, 'tasks' => $tasks, 'more' => $more];
    }

    /**
     * @param  array<string, mixed>  $sections
     */
    public static function isEmpty(array $sections): bool
    {
        return $sections['changes'] === [] && $sections['people'] === [] && $sections['followed'] === [] && $sections['tasks'] === [];
    }

    /**
     * @return Builder<Comment>
     */
    private function comments(NotificationPreference $preference, CarbonImmutable $since, CarbonImmutable $until): Builder
    {
        return Comment::query()->withoutGlobalScopes()->outsideCommittees()->outsideTrash()
            ->whereNull('deleted_at')
            ->where('workspace_id', $preference->workspace_id)
            ->where('created_at', '>', $since)->where('created_at', '<=', $until)
            ->where(fn ($q) => $q->where('author_type', '!=', 'user')->orWhere('author_id', '!=', (string) $preference->user_id))
            ->with('author')
            ->orderBy('created_at');
    }

    /**
     * A task about a Kommissions-Entscheid: a link only (rule 2).
     *
     * @return array<string, string|null>
     */
    private function task(Task $task, string $slug, CarbonImmutable $today): array
    {
        $committee = CommitteeVisibility::isCommitteeContent($task);

        return [
            'where' => null,
            'text' => $committee ? __('tasks.digest.committee') : $task->title,
            'when' => $task->due_on !== null && $task->due_on->lt($today->startOfDay())
                ? __('tasks.digest.overdue', ['date' => $task->due_on->format('d.m.Y')])
                : __('tasks.digest.due_today'),
            'url' => route('workspaces.tasks.index', $slug),
        ];
    }

    /**
     * @return array<string, string|null>
     */
    private function item(Comment $comment, ?string $where): array
    {
        $author = $comment->author;

        return [
            'where' => $where,
            'author' => $author instanceof Actor ? $author->actorName() : null,
            'text' => $comment->kind === CommentKind::ContactLog ? null : CommentText::excerpt($comment, 300),
            'contact' => $comment->kind === CommentKind::ContactLog ? '1' : null,
            'url' => CommentText::url($comment),
        ];
    }

    /**
     * @template T
     *
     * @param  Collection<int, T>  $rows
     * @param  array<string, int>  $more
     * @param  callable(T): array<string, string|null>  $map
     * @return list<array<string, string|null>>
     */
    private function take(Collection $rows, string $key, array &$more, callable $map): array
    {
        if ($rows->count() > self::LIMIT) {
            $more[$key] = $rows->count() - self::LIMIT;
        }

        return array_values($rows->take(self::LIMIT)->map($map)->all());
    }

    private static function affairName(Affair $affair): string
    {
        return trim(($affair->short_number ?? '').' '.$affair->title);
    }
}

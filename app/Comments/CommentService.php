<?php

namespace App\Comments;

use App\Committees\CommitteeVisibility;
use App\Contracts\Actor;
use App\Enums\CommentKind;
use App\Enums\ContactChannel;
use App\Enums\Stance;
use App\Models\Affair;
use App\Models\Comment;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Notifications\MentionedInComment;
use App\Notifications\RepliedToComment;
use App\Support\Audit;
use App\Support\RichText\InvalidRichTextException;
use App\Support\RichText\TiptapRenderer;
use App\Tally\AssessmentChange;
use App\Tally\AssessmentService;
use App\Tally\ScenarioRoster;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Notes and contact logs (PLAN.md §7.2). A contact log can carry the stance
 * that resulted from the contact; it is written into the main scenario of
 * the chosen vote through AssessmentService (history, live update, undo).
 */
class CommentService
{
    public function __construct(
        private readonly AssessmentService $assessments,
        private readonly ScenarioRoster $scenarios,
    ) {}

    /**
     * @param  array<string, mixed>  $body  Tiptap JSON
     * @param  array{date?: string|null, channel?: ContactChannel|null, stance?: Stance|null, vote?: Vote|null}  $contact
     */
    public function create(
        Workspace $workspace,
        ?Affair $affair,
        string $subjectType,
        string $subjectId,
        array $body,
        CommentKind $kind,
        Actor $author,
        ?Comment $parent = null,
        array $contact = [],
        ?string $contextVoteId = null,
    ): Comment {
        $rendered = $this->render($workspace->id, $body, $author);

        return DB::transaction(function () use ($workspace, $affair, $subjectType, $subjectId, $body, $kind, $author, $parent, $contact, $rendered, $contextVoteId) {
            $comment = new Comment([
                // Null: a general note about a member (D-058).
                'affair_id' => $affair?->id,
                // Replies belong to the subject of the thread.
                'commentable_type' => $parent->commentable_type ?? $subjectType,
                'commentable_id' => $parent->commentable_id ?? $subjectId,
                'parent_id' => $parent?->id,
                'kind' => $kind,
                'body_json' => $body,
                'body_html' => $rendered['html'],
                'body_text' => $rendered['text'],
                'contact_date' => $kind === CommentKind::ContactLog ? ($contact['date'] ?? null) : null,
                'contact_channel' => $kind === CommentKind::ContactLog ? ($contact['channel'] ?? null) : null,
                // Replies stay in the context of their thread (D-103).
                'context_vote_id' => $parent !== null ? $parent->context_vote_id : $contextVoteId,
            ]);
            $comment->workspace_id = $workspace->id;
            $comment->setActor('author', $author);

            $stance = $contact['stance'] ?? null;
            $vote = $contact['vote'] ?? null;

            if ($kind === CommentKind::ContactLog && $stance !== null && $vote !== null && $comment->commentable_type === 'person') {
                $comment->resulting_stance = $stance;
                $comment->resulting_vote_id = $vote->id;
                $comment->resulting_batch_id = $this->applyStance($vote, (int) $comment->commentable_id, $stance, $author);
            }

            $comment->save();
            $mentioned = $this->syncMentions($comment, $rendered['mentions'], $author);
            $this->notifyReply($comment, $parent, $author, $mentioned);

            return $comment;
        });
    }

    /**
     * @param  array<string, mixed>  $body
     */
    public function update(Comment $comment, array $body, Actor $author): Comment
    {
        $rendered = $this->render($comment->workspace_id, $body, $author);

        DB::transaction(function () use ($comment, $body, $rendered, $author) {
            $comment->fill([
                'body_json' => $body,
                'body_html' => $rendered['html'],
                'body_text' => $rendered['text'],
                'edited_at' => now(),
            ])->save();

            $this->syncMentions($comment, $rendered['mentions'], $author);
        });

        return $comment;
    }

    public function delete(Comment $comment, Actor $by): void
    {
        $comment->delete();

        Audit::log('comment.deleted', $comment, ['affair_id' => $comment->affair_id, 'kind' => $comment->kind->value], $by instanceof Model ? $by : null);
    }

    /**
     * Members of the workspace, for @mentions.
     *
     * @return array<int, string>
     */
    public static function mentionable(Workspace|string $workspace): array
    {
        $workspace = $workspace instanceof Workspace ? $workspace : Workspace::query()->findOrFail($workspace);

        /** @var array<int, string> $names */
        $names = $workspace->members()->pluck('users.name', 'users.id')->all();

        return $names;
    }

    /**
     * Guests can't mention people (D-071): their mentions stay plain text.
     *
     * @param  array<string, mixed>  $body
     * @return array{html: string, text: string, mentions: list<int>}
     */
    private function render(string $workspaceId, array $body, Actor $author): array
    {
        try {
            return (new TiptapRenderer($author instanceof User ? self::mentionable($workspaceId) : []))->render($body);
        } catch (InvalidRichTextException $e) {
            throw ValidationException::withMessages(['body' => __('comments.invalid_body')]);
        }
    }

    private function applyStance(Vote $vote, int $personId, Stance $stance, Actor $author): string
    {
        $scenario = $this->scenarios->mainScenario($vote);

        if (! Gate::forUser($author)->allows('assess', $scenario)) {
            throw ValidationException::withMessages(['resulting_stance' => __($scenario->isFrozen() ? 'results.frozen' : 'comments.cannot_assess')]);
        }

        $result = $this->assessments->apply($scenario, [new AssessmentChange($personId, $stance, source: 'direct_contact')], $author);

        return $result['batch_id'];
    }

    /**
     * Stores mentions and notifies people mentioned for the first time
     * (never the author, never people outside the workspace, never people
     * who can't see the comment). E-mail only if they want it (D-107).
     *
     * @param  list<int>  $userIds
     * @return list<int> who was notified
     */
    private function syncMentions(Comment $comment, array $userIds, Actor $author): array
    {
        $already = $comment->mentions()->pluck('users.id')->all();
        $comment->mentions()->sync($userIds);

        $new = array_diff($userIds, $already, $author instanceof User ? [$author->id] : []);
        if ($new === []) {
            return [];
        }

        $notified = [];
        foreach (User::query()->whereKey($new)->whereNull('deactivated_at')->get() as $user) {
            if (! self::maySee($user, $comment)) {
                continue;
            }

            $byMail = NotificationPreference::for($user, $comment->workspace_id)->mentions;
            $user->notify(new MentionedInComment($comment, $author->actorName(), $byMail));
            $comment->mentions()->updateExistingPivot($user->id, ['notified_at' => now()]);
            $notified[] = $user->id;
        }

        return $notified;
    }

    /**
     * Tells the author of the comment replied to, unless they wrote the
     * reply or were just mentioned in it (D-107). Guests hear nothing.
     *
     * @param  list<int>  $mentioned
     */
    private function notifyReply(Comment $reply, ?Comment $parent, Actor $author, array $mentioned): void
    {
        if ($parent === null || $parent->author_type !== 'user' || $parent->actorIs('author', $author)) {
            return;
        }

        $user = User::query()->whereKey((int) $parent->author_id)->whereNull('deactivated_at')->first();
        if ($user === null || in_array($user->id, $mentioned, true) || ! $user->workspaces()->whereKey($reply->workspace_id)->exists() || ! self::maySee($user, $reply)) {
            return;
        }

        $byMail = NotificationPreference::for($user, $reply->workspace_id)->replies;
        $user->notify(new RepliedToComment($reply, $author->actorName(), $byMail));
    }

    private static function maySee(User $user, Comment $comment): bool
    {
        if ($comment->context_vote_id === null) {
            return true;
        }

        $vote = Vote::withTrashed()->withoutGlobalScopes()->find($comment->context_vote_id);

        return $vote === null || CommitteeVisibility::canSee($user, $vote);
    }
}

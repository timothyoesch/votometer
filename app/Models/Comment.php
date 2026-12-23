<?php

namespace App\Models;

use App\Enums\CommentKind;
use App\Enums\ContactChannel;
use App\Enums\Stance;
use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasActors;
use App\Models\Concerns\HasCommitteeVisibility;
use App\Models\Concerns\HidesTrashedParents;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A note or a contact log (PLAN.md §7.2). Belongs to an affair (subject: the
 * affair, a vote, a scenario or a person), or is a general note about a
 * person without an affair (D-058).
 *
 * @property string $id
 * @property string $workspace_id
 * @property string|null $affair_id null: general note about a person (D-058)
 * @property string $commentable_type affair|vote|scenario|person
 * @property string $commentable_id
 * @property string|null $context_vote_id The Entscheid it was written in (D-103).
 * @property string|null $parent_id
 * @property CommentKind $kind
 * @property array<string, mixed> $body_json
 * @property string $body_html
 * @property string $body_text
 * @property string $author_type
 * @property string $author_id
 * @property CarbonImmutable|null $contact_date
 * @property ContactChannel|null $contact_channel
 * @property Stance|null $resulting_stance
 * @property string|null $resulting_vote_id
 * @property string|null $resulting_batch_id
 * @property CarbonImmutable|null $edited_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read Affair|null $affair
 * @property-read Vote|null $resultingVote
 */
class Comment extends Model
{
    use BelongsToWorkspace, HasActors, HasCommitteeVisibility, HasUuids, HidesTrashedParents, SoftDeletes;

    public const SUBJECTS = ['affair', 'vote', 'scenario', 'person'];

    protected $guarded = ['id', 'workspace_id'];

    protected function casts(): array
    {
        return [
            'kind' => CommentKind::class,
            'contact_channel' => ContactChannel::class,
            'resulting_stance' => Stance::class,
            'body_json' => 'array',
            'contact_date' => 'immutable_date',
            'edited_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Affair, $this>
     */
    public function affair(): BelongsTo
    {
        return $this->belongsTo(Affair::class);
    }

    /**
     * @return BelongsTo<Vote, $this>
     */
    public function contextVote(): BelongsTo
    {
        return $this->belongsTo(Vote::class, 'context_vote_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function commentable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function author(): MorphTo
    {
        return $this->actorRelation('author');
    }

    /**
     * @return BelongsTo<Comment, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Comment::class, 'parent_id');
    }

    /**
     * @return HasMany<Comment, $this>
     */
    public function replies(): HasMany
    {
        return $this->hasMany(Comment::class, 'parent_id')->oldest();
    }

    /**
     * @return BelongsTo<Vote, $this>
     */
    public function resultingVote(): BelongsTo
    {
        return $this->belongsTo(Vote::class, 'resulting_vote_id');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function mentions(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'comment_mentions')->withPivot('notified_at');
    }
}

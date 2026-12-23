<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasCommitteeVisibility;
use App\Models\Concerns\HidesTrashedParents;
use App\Models\Parliament\Person;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A task (D-108). With a Kommissions-Entscheid it follows its visibility.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $title
 * @property string|null $body
 * @property int|null $assignee_id
 * @property CarbonImmutable|null $due_on
 * @property CarbonImmutable|null $done_at
 * @property int|null $done_by
 * @property string|null $affair_id
 * @property string|null $vote_id
 * @property int|null $person_id
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $assignee
 * @property-read Affair|null $affair
 * @property-read Vote|null $vote
 * @property-read Person|null $person
 */
class Task extends Model
{
    use BelongsToWorkspace, HasCommitteeVisibility, HasUuids, HidesTrashedParents;

    protected $fillable = ['title', 'body', 'assignee_id', 'due_on', 'affair_id', 'vote_id', 'person_id'];

    protected function casts(): array
    {
        return [
            'due_on' => 'immutable_date',
            'done_at' => 'immutable_datetime',
        ];
    }

    public function isDone(): bool
    {
        return $this->done_at !== null;
    }

    public function isOverdue(): bool
    {
        return ! $this->isDone() && $this->due_on !== null && $this->due_on->lt(CarbonImmutable::today());
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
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
    public function vote(): BelongsTo
    {
        return $this->belongsTo(Vote::class);
    }

    /**
     * @return BelongsTo<Person, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}

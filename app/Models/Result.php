<?php

namespace App\Models;

use App\Enums\MajorityRule;
use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\Trashable;
use App\Models\Parliament\OfficialVote;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An official result that a workspace added to an affair (D-082). Counts and
 * votings are global parliament data (OfficialVote); title and majority rule
 * belong to the workspace. Votes can be compared with it.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $affair_id
 * @property int $official_vote_id
 * @property string $title
 * @property MajorityRule $majority_rule For the result on its own; a vote uses its own rule.
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Affair $affair
 * @property-read OfficialVote $officialVote
 * @property int|null $deleted_by Who put it into the trash (D-111).
 */
class Result extends Model
{
    use BelongsToWorkspace, HasUuids, Trashable;

    protected $fillable = ['title', 'majority_rule'];

    protected function casts(): array
    {
        return ['majority_rule' => MajorityRule::class];
    }

    /**
     * @return BelongsTo<Affair, $this>
     */
    public function affair(): BelongsTo
    {
        return $this->belongsTo(Affair::class);
    }

    /**
     * @return BelongsTo<OfficialVote, $this>
     */
    public function officialVote(): BelongsTo
    {
        return $this->belongsTo(OfficialVote::class);
    }

    /**
     * Votes compared with this result.
     *
     * @return HasMany<Vote, $this>
     */
    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }
}

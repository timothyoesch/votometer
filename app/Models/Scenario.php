<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasActors;
use App\Models\Concerns\HasCommitteeVisibility;
use App\Models\Concerns\Trashable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One full set of assessments for a vote (PLAN.md §3.3). Every vote has one
 * main scenario; branching, comparing and locking come in Phase 7.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $vote_id
 * @property string|null $parent_scenario_id
 * @property string $name
 * @property string|null $description
 * @property bool $is_main
 * @property int|null $created_by
 * @property string|null $created_by_guest_id
 * @property string|null $locked_by_type
 * @property string|null $locked_by_id
 * @property CarbonImmutable|null $locked_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Vote $vote
 * @property int|null $deleted_by Who put it into the trash (D-111).
 */
class Scenario extends Model
{
    use BelongsToWorkspace, HasActors, HasCommitteeVisibility, HasUuids, Trashable;

    protected $fillable = ['name', 'description', 'is_main'];

    protected function casts(): array
    {
        return ['is_main' => 'boolean', 'locked_at' => 'immutable_datetime'];
    }

    /**
     * Read-only: locked by someone, or frozen.
     */
    public function isLocked(): bool
    {
        return $this->locked_at !== null || $this->isFrozen();
    }

    /**
     * The vote has its official result: expectations stay as they were (D-076).
     */
    public function isFrozen(): bool
    {
        return $this->vote->hasResult();
    }

    /**
     * @return BelongsTo<Vote, $this>
     */
    public function vote(): BelongsTo
    {
        return $this->belongsTo(Vote::class);
    }

    /**
     * @return HasMany<Assessment, $this>
     */
    public function assessments(): HasMany
    {
        return $this->hasMany(Assessment::class);
    }

    /**
     * @return HasMany<ScenarioVerification, $this>
     */
    public function verifications(): HasMany
    {
        return $this->hasMany(ScenarioVerification::class)->latest('verified_at')->latest('id');
    }

    /**
     * @return BelongsTo<Scenario, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Scenario::class, 'parent_scenario_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function lockedBy(): MorphTo
    {
        return $this->actorRelation('locked_by');
    }

    /**
     * @return HasMany<AssessmentEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(AssessmentEvent::class);
    }
}

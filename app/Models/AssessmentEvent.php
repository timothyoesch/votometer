<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasActors;
use App\Models\Concerns\HasCommitteeVisibility;
use App\Models\Parliament\Person;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Append-only history of assessments (PLAN.md §3.5, D-021). Never updated.
 *
 * @property int $id
 * @property string $workspace_id
 * @property string $scenario_id
 * @property int $person_id
 * @property string $batch_id
 * @property string|null $undo_of_batch_id
 * @property string|null $actor_type
 * @property string|null $actor_id
 * @property string $old_stance
 * @property string $new_stance
 * @property string|null $old_confidence
 * @property string|null $new_confidence
 * @property string|null $old_source
 * @property string|null $new_source
 * @property string|null $old_note
 * @property string|null $new_note
 * @property CarbonImmutable $created_at
 * @property-read Person $person
 */
class AssessmentEvent extends Model
{
    use BelongsToWorkspace, HasActors, HasCommitteeVisibility;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<Person, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function actor(): MorphTo
    {
        return $this->actorRelation('actor');
    }
}

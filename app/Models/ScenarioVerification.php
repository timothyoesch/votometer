<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasActors;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property int $id
 * @property string $workspace_id
 * @property string $scenario_id
 * @property string $verified_by_type
 * @property string $verified_by_id
 * @property string|null $comment
 * @property string $state_hash
 * @property CarbonImmutable $verified_at
 */
class ScenarioVerification extends Model
{
    use BelongsToWorkspace, HasActors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['verified_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<Scenario, $this>
     */
    public function scenario(): BelongsTo
    {
        return $this->belongsTo(Scenario::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function verifiedBy(): MorphTo
    {
        return $this->actorRelation('verified_by');
    }
}

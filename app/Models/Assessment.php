<?php

namespace App\Models;

use App\Enums\AssessmentSource;
use App\Enums\Confidence;
use App\Enums\Stance;
use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasActors;
use App\Models\Concerns\HasCommitteeVisibility;
use App\Models\Parliament\Person;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Expected button of one member in one scenario. Written only through
 * AssessmentService, which also writes the history.
 *
 * @property int $id
 * @property string $workspace_id
 * @property string $scenario_id
 * @property int $person_id
 * @property Stance $stance
 * @property Confidence|null $confidence
 * @property AssessmentSource|null $source
 * @property string|null $note
 * @property bool $off_roster
 * @property string|null $updated_by_type
 * @property string|null $updated_by_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Person $person
 * @property-read Scenario $scenario
 */
class Assessment extends Model
{
    use BelongsToWorkspace, HasActors, HasCommitteeVisibility;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'stance' => Stance::class,
            'confidence' => Confidence::class,
            'source' => AssessmentSource::class,
            'off_roster' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Person, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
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
    public function updatedBy(): MorphTo
    {
        return $this->actorRelation('updated_by');
    }
}

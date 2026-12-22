<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Parliament\Person;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * «X wird vertreten durch Y» in a Kommissions-Entscheid (D-106). Reached only
 * through its Entscheid, so it shares the Entscheid's visibility (D-103).
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $vote_id
 * @property int $person_id
 * @property int $substitute_person_id
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Person $person
 * @property-read Person $substitute
 */
class VoteSubstitution extends Model
{
    use BelongsToWorkspace, HasUuids;

    protected $fillable = ['person_id', 'substitute_person_id'];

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

    /**
     * @return BelongsTo<Person, $this>
     */
    public function substitute(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'substitute_person_id');
    }
}

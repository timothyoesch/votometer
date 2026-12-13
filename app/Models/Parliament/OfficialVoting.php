<?php

namespace App\Models\Parliament;

use App\Enums\OfficialDecision;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How one member voted in an official vote.
 *
 * @property int $id
 * @property int $official_vote_id
 * @property int $person_id
 * @property OfficialDecision $decision
 */
class OfficialVoting extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['decision' => OfficialDecision::class];
    }

    /**
     * @return BelongsTo<OfficialVote, $this>
     */
    public function vote(): BelongsTo
    {
        return $this->belongsTo(OfficialVote::class, 'official_vote_id');
    }

    /**
     * @return BelongsTo<Person, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}

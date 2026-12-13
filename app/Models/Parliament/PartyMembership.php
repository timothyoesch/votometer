<?php

namespace App\Models\Parliament;

use App\Models\Concerns\HasPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $parl_id
 * @property int $person_id
 * @property int $party_id
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable|null $end_date
 * @property-read Person $person
 * @property-read Party $party
 */
class PartyMembership extends Model
{
    use HasPeriod;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['start_date' => 'immutable_date', 'end_date' => 'immutable_date'];
    }

    /**
     * @return BelongsTo<Person, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /**
     * @return BelongsTo<Party, $this>
     */
    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }
}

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
 * @property int $parl_group_id
 * @property string|null $function
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable|null $end_date
 * @property-read Person $person
 * @property-read ParlGroup $parlGroup
 */
class ParlGroupMembership extends Model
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
     * @return BelongsTo<ParlGroup, $this>
     */
    public function parlGroup(): BelongsTo
    {
        return $this->belongsTo(ParlGroup::class);
    }
}

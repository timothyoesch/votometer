<?php

namespace App\Models\Parliament;

use App\Enums\Council;
use App\Models\Concerns\HasPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * President of a council for one term (from the Büro committee, D-033).
 *
 * @property int $id
 * @property string $parl_id
 * @property int $person_id
 * @property Council $council
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable|null $end_date
 * @property-read Person $person
 */
class CouncilPresidency extends Model
{
    use HasPeriod;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'council' => Council::class,
            'start_date' => 'immutable_date',
            'end_date' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<Person, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}

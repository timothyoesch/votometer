<?php

namespace App\Models\Parliament;

use App\Enums\Council;
use App\Models\Concerns\HasPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member's seat from one day to another (D-097). Written by the nightly
 * sync: OData only knows today's seats.
 *
 * @property int $id
 * @property int $person_id
 * @property Council $council
 * @property int $seat_number
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable|null $end_date
 * @property bool $backfilled Start taken from the mandate, not seen by the sync.
 * @property-read Person $person
 */
class SeatAssignment extends Model
{
    use HasPeriod;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'council' => Council::class,
            'start_date' => 'immutable_date',
            'end_date' => 'immutable_date',
            'backfilled' => 'boolean',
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

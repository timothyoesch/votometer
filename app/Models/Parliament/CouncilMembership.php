<?php

namespace App\Models\Parliament;

use App\Enums\Council;
use App\Models\Concerns\HasPeriod;
use Carbon\CarbonImmutable;
use Database\Factories\Parliament\CouncilMembershipFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One mandate in the NR or SR (OData `MemberCouncilHistory`).
 *
 * @property int $id
 * @property string $parl_id
 * @property int $person_id
 * @property Council $council
 * @property int|null $canton_id
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable|null $end_date
 * @property int|null $seat_number Only on today's mandates (OData `SeatOrganisation*`).
 * @property array<string, mixed>|null $raw
 * @property-read Person $person
 * @property-read Canton|null $canton
 */
class CouncilMembership extends Model
{
    /** @use HasFactory<CouncilMembershipFactory> */
    use HasFactory, HasPeriod;

    protected $guarded = [];

    protected $hidden = ['raw'];

    protected function casts(): array
    {
        return [
            'council' => Council::class,
            'start_date' => 'immutable_date',
            'end_date' => 'immutable_date',
            'raw' => 'array',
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
     * @return BelongsTo<Canton, $this>
     */
    public function canton(): BelongsTo
    {
        return $this->belongsTo(Canton::class);
    }
}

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
 * @property int $committee_id
 * @property int|null $function_code 1 = Mitglied, 2 = Präsident/in, …
 * @property string|null $function
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable|null $end_date
 * @property-read Person $person
 * @property-read Committee $committee
 */
class CommitteeMembership extends Model
{
    use HasPeriod;

    public const FUNCTION_PRESIDENT = 2;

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
     * @return BelongsTo<Committee, $this>
     */
    public function committee(): BelongsTo
    {
        return $this->belongsTo(Committee::class);
    }
}

<?php

namespace App\Models\Parliament;

use App\Enums\Council;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $parl_id
 * @property int $official_affair_id
 * @property int|null $official_bill_id
 * @property int|null $person_id
 * @property int $person_number
 * @property Council|null $council
 * @property int|null $committee_id
 */
class Rapporteur extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['council' => Council::class];
    }

    /**
     * @return BelongsTo<Person, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /**
     * @return BelongsTo<OfficialBill, $this>
     */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(OfficialBill::class, 'official_bill_id');
    }
}

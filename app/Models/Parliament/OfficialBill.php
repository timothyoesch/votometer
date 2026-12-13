<?php

namespace App\Models\Parliament;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A draft (Vorlage) of an affair, e.g. "21.426-1" «Bundesgesetz».
 *
 * @property int $id
 * @property string $parl_id
 * @property int $official_affair_id
 * @property int $bill_number
 * @property string $number
 * @property string|null $title_de
 * @property string|null $title_fr
 * @property array<string, mixed>|null $raw
 */
class OfficialBill extends Model
{
    protected $guarded = [];

    protected $hidden = ['raw'];

    protected function casts(): array
    {
        return ['raw' => 'array'];
    }

    /**
     * @return BelongsTo<OfficialAffair, $this>
     */
    public function affair(): BelongsTo
    {
        return $this->belongsTo(OfficialAffair::class, 'official_affair_id');
    }
}

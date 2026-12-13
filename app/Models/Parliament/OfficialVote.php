<?php

namespace App\Models\Parliament;

use App\Enums\Council;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An official vote. NR from OData, SR from OpenParlData (D-014). Imported in Phase 6.
 *
 * @property int $id
 * @property Council $council
 * @property string $source odata|openparldata
 * @property string $source_id
 * @property CarbonImmutable|null $voted_at
 * @property int|null $official_affair_id
 * @property int|null $official_bill_id
 * @property string|null $registration_number
 * @property string|null $subject
 * @property string|null $meaning_yes
 * @property string|null $meaning_no
 * @property int|null $yes_count
 * @property int|null $no_count
 * @property int|null $abstain_count
 * @property int|null $absent_count
 * @property array<string, mixed>|null $raw
 */
class OfficialVote extends Model
{
    protected $guarded = [];

    protected $hidden = ['raw'];

    protected function casts(): array
    {
        return [
            'council' => Council::class,
            'voted_at' => 'immutable_datetime',
            'raw' => 'array',
        ];
    }

    /**
     * @return BelongsTo<OfficialAffair, $this>
     */
    public function affair(): BelongsTo
    {
        return $this->belongsTo(OfficialAffair::class, 'official_affair_id');
    }

    /**
     * @return HasMany<OfficialVoting, $this>
     */
    public function votings(): HasMany
    {
        return $this->hasMany(OfficialVoting::class);
    }
}

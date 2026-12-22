<?php

namespace App\Models\Parliament;

use App\Enums\Council;
use App\Enums\MajorityRule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An official vote. NR from OData, SR from OpenParlData (D-014).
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
 * @property CarbonImmutable|null $synced_at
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
            'synced_at' => 'immutable_datetime',
            'raw' => 'array',
        ];
    }

    /**
     * accepted | rejected | tie. A tie doesn't normally appear: the president's
     * casting vote is recorded as a regular Ja or Nein.
     */
    public function outcome(MajorityRule $rule): string
    {
        if ($rule === MajorityRule::AbsoluteMembers) {
            return $this->yes_count >= intdiv($this->council->size(), 2) + 1 ? 'accepted' : 'rejected';
        }

        return match ($this->yes_count <=> $this->no_count) {
            1 => 'accepted',
            -1 => 'rejected',
            0 => 'tie',
        };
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

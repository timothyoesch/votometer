<?php

namespace App\Models\Parliament;

use App\Enums\Council;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $parl_number
 * @property string|null $abbreviation
 * @property string $name_de
 * @property string|null $name_fr
 * @property Council|null $council Null for joint committees of both councils.
 * @property string|null $type «Ständig» or «Spezial»
 * @property bool $is_subcommittee
 * @property int|null $main_committee_number `parl_number` of the main committee, for Subkommissionen.
 * @property-read Committee|null $mainCommittee
 */
class Committee extends Model
{
    /** `CommitteeTypeName` of the permanent committees. */
    public const TYPE_PERMANENT = 'Ständig';

    protected $guarded = [];

    /** Bureaus and presidencies prepare the sessions; they decide no Entscheid. */
    public const NOT_DECIDING_PREFIXES = ['Bü-', 'Präs-'];

    protected function casts(): array
    {
        return ['council' => Council::class, 'is_subcommittee' => 'boolean'];
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function mainCommittee(): BelongsTo
    {
        return $this->belongsTo(self::class, 'main_committee_number', 'parl_number');
    }

    /**
     * Kommissionen and Subkommissionen that may decide an Entscheid today:
     * one council, no bureau or presidency, with current members (D-090, D-102).
     *
     * @param  Builder<self>  $query
     */
    public function scopeDeciding(Builder $query): void
    {
        $today = now()->toDateString();

        $query->whereNotNull('council')
            ->where(function (Builder $q) {
                foreach (self::NOT_DECIDING_PREFIXES as $prefix) {
                    $q->where('abbreviation', 'not like', $prefix.'%');
                }
            })
            ->whereHas('memberships', fn (Builder $m) => $m->where('start_date', '<=', $today)
                ->where(fn (Builder $w) => $w->whereNull('end_date')->orWhere('end_date', '>=', $today)));
    }

    /**
     * @return HasMany<CommitteeMembership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(CommitteeMembership::class);
    }
}

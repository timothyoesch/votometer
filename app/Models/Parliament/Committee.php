<?php

namespace App\Models\Parliament;

use App\Enums\Council;
use Illuminate\Database\Eloquent\Model;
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
 */
class Committee extends Model
{
    /** `CommitteeTypeName` of the permanent committees. */
    public const TYPE_PERMANENT = 'Ständig';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['council' => Council::class, 'is_subcommittee' => 'boolean'];
    }

    /**
     * @return HasMany<CommitteeMembership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(CommitteeMembership::class);
    }
}

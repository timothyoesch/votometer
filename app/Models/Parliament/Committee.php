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
 * @property string|null $type
 */
class Committee extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['council' => Council::class];
    }

    /**
     * @return HasMany<CommitteeMembership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(CommitteeMembership::class);
    }
}

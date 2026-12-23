<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Parliament\Committee;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A Kreis: the people in a workspace who may see the Kommissions-Entscheide
 * of certain Kommissionen (D-102). Access also needs the current
 * Kommissions-Vereinbarung and two-factor login (`User::hasCommitteeAccess`).
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $name
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, User> $members
 * @property-read Collection<int, Committee> $committees
 */
class Circle extends Model
{
    use BelongsToWorkspace, HasUuids;

    protected $fillable = ['name', 'created_by'];

    /**
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot(['added_by', 'created_at']);
    }

    /**
     * @return BelongsToMany<Committee, $this>
     */
    public function committees(): BelongsToMany
    {
        return $this->belongsToMany(Committee::class);
    }
}

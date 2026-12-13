<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Carbon\CarbonImmutable;
use Database\Factories\LabelFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A workspace's own, finer topic, e.g. «Tierschutz» (PLAN.md §7.1).
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $name
 * @property string $color
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Label extends Model
{
    /** @use HasFactory<LabelFactory> */
    use BelongsToWorkspace, HasFactory, HasUuids;

    protected $fillable = ['name', 'color'];

    /**
     * @return BelongsToMany<Affair, $this>
     */
    public function affairs(): BelongsToMany
    {
        return $this->belongsToMany(Affair::class);
    }
}

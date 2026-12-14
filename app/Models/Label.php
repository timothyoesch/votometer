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
     * Colours for labels created on the fly (label picker), readable as
     * badge backgrounds in light and dark mode.
     */
    public const array PALETTE = ['#2563EB', '#16A34A', '#DC2626', '#D97706', '#7C3AED', '#DB2777', '#0891B2', '#4D7C0F', '#9333EA', '#475569'];

    /**
     * A stable palette colour for a name, so the same name gets the same colour.
     */
    public static function colorFor(string $name): string
    {
        return self::PALETTE[crc32(mb_strtolower($name)) % count(self::PALETTE)];
    }

    /**
     * @return BelongsToMany<Affair, $this>
     */
    public function affairs(): BelongsToMany
    {
        return $this->belongsToMany(Affair::class);
    }
}

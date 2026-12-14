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
     * The default colours: offered on the labels page and used for labels
     * created on the fly (label picker). All are dark enough for white text.
     */
    public const array PALETTE = [
        '#DC2626', '#EA580C', '#D97706', '#65A30D', '#16A34A', '#0D9488',
        '#0891B2', '#2563EB', '#4F46E5', '#7C3AED', '#C026D3', '#DB2777',
        '#475569', '#78716C',
    ];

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

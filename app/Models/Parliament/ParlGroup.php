<?php

namespace App\Models\Parliament;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $parl_number
 * @property string $code
 * @property string $abbreviation
 * @property string $name_de
 * @property string|null $name_fr
 * @property string|null $color_hex Colour from the parliament data.
 * @property string|null $color_override Colour set by an admin; wins over color_hex.
 * @property bool $active
 * @property-read string $color
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class ParlGroup extends Model
{
    public const DEFAULT_COLOR = '#9CA3AF';

    protected $guarded = [];

    protected $appends = ['color'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function getColorAttribute(): string
    {
        return $this->color_override ?? $this->color_hex ?? self::DEFAULT_COLOR;
    }

    /**
     * @return HasMany<ParlGroupMembership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(ParlGroupMembership::class);
    }

    /**
     * Normalises both colour formats of the API to #RRGGBB (docs/parliament-api.md §4.5):
     * "0x0094EB" (ParlGroup) and ARGB "#FF00BFFF" (Voting).
     */
    public static function normalizeColor(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $hex = strtoupper((string) preg_replace('/^(0x|#)/i', '', trim($value)));

        if (strlen($hex) === 8) {
            $hex = substr($hex, 2);
        }

        return preg_match('/^[0-9A-F]{6}$/', $hex) === 1 ? '#'.$hex : null;
    }
}

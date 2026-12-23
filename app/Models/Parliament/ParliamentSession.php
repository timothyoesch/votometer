<?php

namespace App\Models\Parliament;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A session of the Federal Assembly, from OData `Session` or entered by a
 * super admin (D-096). The sync never touches the ones entered by hand.
 *
 * @property int $id
 * @property int|null $parl_id
 * @property string $source odata|manual
 * @property string $name
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable $end_date
 */
class ParliamentSession extends Model
{
    public const SOURCE_ODATA = 'odata';

    public const SOURCE_MANUAL = 'manual';

    protected $guarded = [];

    protected $attributes = ['source' => self::SOURCE_MANUAL];

    public function isManual(): bool
    {
        return $this->source === self::SOURCE_MANUAL;
    }

    protected function casts(): array
    {
        return [
            'start_date' => 'immutable_date',
            'end_date' => 'immutable_date',
        ];
    }
}

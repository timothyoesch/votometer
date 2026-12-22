<?php

namespace App\Models\Parliament;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A session of the Federal Assembly, from OData `Session`.
 *
 * @property int $id
 * @property int $parl_id
 * @property string $name
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable $end_date
 */
class ParliamentSession extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'start_date' => 'immutable_date',
            'end_date' => 'immutable_date',
        ];
    }
}

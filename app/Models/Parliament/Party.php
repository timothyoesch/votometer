<?php

namespace App\Models\Parliament;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $parl_number
 * @property string|null $abbreviation
 * @property string $name_de
 * @property string|null $name_fr
 * @property CarbonImmutable|null $start_date
 * @property CarbonImmutable|null $end_date
 */
class Party extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['start_date' => 'immutable_date', 'end_date' => 'immutable_date'];
    }
}

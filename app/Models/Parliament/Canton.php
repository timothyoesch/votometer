<?php

namespace App\Models\Parliament;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $parl_number
 * @property string $abbreviation
 * @property string $name_de
 * @property string|null $name_fr
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Canton extends Model
{
    protected $guarded = [];
}

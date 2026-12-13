<?php

namespace App\Models\Parliament;

use Illuminate\Database\Eloquent\Model;

/**
 * Affair type (OData `BusinessType`), e.g. «Motion» / «Mo.».
 *
 * @property int $id
 * @property int $parl_id
 * @property string $name_de
 * @property string|null $name_fr
 * @property string|null $abbreviation_de
 * @property string|null $abbreviation_fr
 */
class BusinessType extends Model
{
    protected $guarded = [];
}

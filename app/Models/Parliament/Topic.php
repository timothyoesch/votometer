<?php

namespace App\Models\Parliament;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Official thematic area (OData `Tags`), e.g. «Umwelt».
 *
 * @property int $id
 * @property int $parl_tag_id
 * @property string $name_de
 * @property string|null $name_fr
 */
class Topic extends Model
{
    protected $guarded = [];

    /**
     * @return BelongsToMany<OfficialAffair, $this>
     */
    public function affairs(): BelongsToMany
    {
        return $this->belongsToMany(OfficialAffair::class);
    }
}

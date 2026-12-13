<?php

namespace App\Models\Parliament;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $official_affair_id
 * @property string $related_short_number
 * @property string|null $related_title
 * @property string|null $related_type_abbreviation
 * @property int|null $related_official_affair_id
 * @property string|null $relation_type
 */
class OfficialAffairRelation extends Model
{
    protected $guarded = [];

    /**
     * @return BelongsTo<OfficialAffair, $this>
     */
    public function affair(): BelongsTo
    {
        return $this->belongsTo(OfficialAffair::class, 'official_affair_id');
    }

    /**
     * @return BelongsTo<OfficialAffair, $this>
     */
    public function related(): BelongsTo
    {
        return $this->belongsTo(OfficialAffair::class, 'related_official_affair_id');
    }
}

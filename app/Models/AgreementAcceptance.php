<?php

namespace App\Models;

use App\Agreements\Agreement;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user accepted a version of an agreement (D-102).
 *
 * @property int $id
 * @property int $user_id
 * @property Agreement $agreement
 * @property int $version
 * @property CarbonImmutable $accepted_at
 */
class AgreementAcceptance extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'agreement', 'version', 'accepted_at'];

    protected function casts(): array
    {
        return ['agreement' => Agreement::class, 'accepted_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

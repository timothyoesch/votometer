<?php

namespace App\Models\Public;

use App\Models\Parliament\OfficialAffair;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Someone who wants e-mails about a Geschäft (D-109). No account, no name.
 *
 * @property int $id
 * @property string $email
 * @property int $official_affair_id
 * @property string $token_hash
 * @property CarbonImmutable|null $confirmed_at
 * @property int|null $last_change_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read OfficialAffair $affair
 */
class Subscription extends Model
{
    protected $table = 'public_subscriptions';

    protected $fillable = ['email', 'official_affair_id'];

    protected function casts(): array
    {
        return ['confirmed_at' => 'immutable_datetime'];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * A new token for the links; returns the plain one, stores its hash.
     */
    public function newToken(): string
    {
        $token = Str::random(48);
        $this->token_hash = self::hashToken($token);

        return $token;
    }

    public static function findByToken(string $token): ?self
    {
        return self::query()->where('token_hash', self::hashToken($token))->first();
    }

    /**
     * @return BelongsTo<OfficialAffair, $this>
     */
    public function affair(): BelongsTo
    {
        return $this->belongsTo(OfficialAffair::class, 'official_affair_id');
    }
}

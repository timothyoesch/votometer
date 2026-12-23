<?php

namespace App\Models;

use App\Enums\SyncStatus;
use App\Enums\SyncType;
use App\Models\Concerns\HasIntegerRouteKey;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One run of a parliament sync job, with its statistics.
 *
 * @property int $id
 * @property SyncType $type
 * @property SyncStatus $status
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable|null $slow_notified_at
 * @property array<string, mixed>|null $stats
 * @property string|null $error
 * @property int|null $triggered_by
 * @property-read User|null $triggeredBy
 */
class SyncRun extends Model
{
    use HasIntegerRouteKey;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'type' => SyncType::class,
            'status' => SyncStatus::class,
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'slow_notified_at' => 'immutable_datetime',
            'stats' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }

    public static function latestOf(SyncType $type): ?self
    {
        return self::query()->where('type', $type)->latest('started_at')->latest('id')->first();
    }
}

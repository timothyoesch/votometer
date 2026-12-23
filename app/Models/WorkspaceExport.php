<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A ZIP of a workspace (D-111), kept for 24 hours.
 *
 * @property string $id
 * @property string $workspace_id
 * @property int|null $requested_by
 * @property string $status pending|ready|failed
 * @property string|null $path
 * @property int|null $size
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $requester
 * @property-read Workspace $workspace
 */
class WorkspaceExport extends Model
{
    use HasUuids;

    public const string DISK = 'local';

    public const int HOURS = 24;

    protected function casts(): array
    {
        return ['finished_at' => 'immutable_datetime', 'expires_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}

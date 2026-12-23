<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What one user wants to hear from one workspace (D-107). Without a row, the
 * defaults apply: mentions and replies by e-mail, no digest.
 *
 * @property int $id
 * @property int $user_id
 * @property string $workspace_id
 * @property bool $mentions
 * @property bool $replies
 * @property bool $digest_changes
 * @property bool $digest_people
 * @property bool $digest_followed
 * @property bool $digest_tasks Due and overdue tasks (D-108).
 * @property CarbonImmutable|null $digest_sent_at
 * @property-read Workspace $workspace
 * @property-read User $user
 */
class NotificationPreference extends Model
{
    public const array FIELDS = ['mentions', 'replies', 'digest_changes', 'digest_people', 'digest_followed', 'digest_tasks'];

    protected $fillable = self::FIELDS;

    protected $attributes = [
        'mentions' => true,
        'replies' => true,
        'digest_changes' => false,
        'digest_people' => false,
        'digest_followed' => false,
        'digest_tasks' => false,
    ];

    protected function casts(): array
    {
        return [
            'mentions' => 'boolean',
            'replies' => 'boolean',
            'digest_changes' => 'boolean',
            'digest_people' => 'boolean',
            'digest_followed' => 'boolean',
            'digest_tasks' => 'boolean',
            'digest_sent_at' => 'immutable_datetime',
        ];
    }

    /**
     * The stored preferences, or the defaults (not saved).
     */
    public static function for(User $user, string $workspaceId): self
    {
        $preference = self::query()->where('user_id', $user->id)->where('workspace_id', $workspaceId)->first();

        if ($preference === null) {
            $preference = new self;
            $preference->user_id = $user->id;
            $preference->workspace_id = $workspaceId;
        }

        return $preference;
    }

    public function wantsDigest(): bool
    {
        return $this->digest_changes || $this->digest_people || $this->digest_followed || $this->digest_tasks;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}

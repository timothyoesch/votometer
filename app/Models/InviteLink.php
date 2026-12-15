<?php

namespace App\Models;

use App\Enums\WorkspaceRole;
use App\Models\Concerns\BelongsToWorkspace;
use Carbon\CarbonImmutable;
use Database\Factories\InviteLinkFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A link that lets people without an account join one affair (PLAN.md §7.4).
 * The token is shown once; the database stores its SHA-256 hash.
 *
 * Revoking ends access for everyone who joined through the link; an expiry
 * date or a full link only stops new guests (D-072).
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $affair_id
 * @property string $token_hash
 * @property string $label
 * @property WorkspaceRole $role editor or viewer
 * @property int|null $max_uses
 * @property int $use_count
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $revoked_at
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property-read Affair|null $affair
 * @property-read User|null $creator
 */
class InviteLink extends Model
{
    /** @use HasFactory<InviteLinkFactory> */
    use BelongsToWorkspace, HasFactory, HasUuids;

    protected $fillable = ['label', 'role', 'max_uses', 'expires_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'role' => WorkspaceRole::class,
            'max_uses' => 'integer',
            'use_count' => 'integer',
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    public static function newToken(): string
    {
        return Str::random(48);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function findByToken(string $token): ?self
    {
        return static::query()->where('token_hash', static::hashToken($token))->first();
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isFull(): bool
    {
        return $this->max_uses !== null && $this->use_count >= $this->max_uses;
    }

    public function acceptsGuests(): bool
    {
        return ! $this->isRevoked() && ! $this->isExpired() && ! $this->isFull();
    }

    /**
     * @return BelongsTo<Affair, $this>
     */
    public function affair(): BelongsTo
    {
        return $this->belongsTo(Affair::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<Guest, $this>
     */
    public function guests(): HasMany
    {
        return $this->hasMany(Guest::class);
    }
}

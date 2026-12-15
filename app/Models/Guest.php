<?php

namespace App\Models;

use App\Contracts\Actor;
use App\Enums\WorkspaceRole;
use App\Models\Concerns\BelongsToWorkspace;
use Carbon\CarbonImmutable;
use Database\Factories\GuestFactory;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone who joined one affair through an invite link, without an account
 * (PLAN.md §7.4). Recognised by a cookie (App\Guests\GuestSession).
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $affair_id
 * @property string $invite_link_id
 * @property string $display_name
 * @property string|null $session_token_hash
 * @property CarbonImmutable|null $last_seen_at
 * @property CarbonImmutable|null $banned_at
 * @property int|null $banned_by
 * @property CarbonImmutable|null $claimed_at
 * @property int|null $claimed_by
 * @property CarbonImmutable|null $created_at
 * @property-read InviteLink $inviteLink
 * @property-read User|null $claimedBy
 */
class Guest extends Model implements Actor, AuthenticatableContract
{
    /** @use HasFactory<GuestFactory> */
    use Authenticatable, BelongsToWorkspace, HasFactory, HasUuids;

    protected $fillable = ['display_name'];

    protected $hidden = ['session_token_hash'];

    protected function casts(): array
    {
        return [
            'last_seen_at' => 'immutable_datetime',
            'banned_at' => 'immutable_datetime',
            'claimed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<InviteLink, $this>
     */
    public function inviteLink(): BelongsTo
    {
        return $this->belongsTo(InviteLink::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function claimedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'claimed_by');
    }

    /**
     * Guests who may use the app right now.
     *
     * @param  Builder<Guest>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('banned_at')->whereNull('claimed_at')
            ->whereHas('inviteLink', fn (Builder $link) => $link->whereNull('revoked_at'));
    }

    public function isActive(): bool
    {
        return $this->banned_at === null && $this->claimed_at === null && ! $this->inviteLink->isRevoked();
    }

    /**
     * The guest's role in an affair: the link's role in their own affair,
     * nothing anywhere else.
     */
    public function roleInAffair(?string $affairId): ?WorkspaceRole
    {
        return $affairId !== null && $affairId === $this->affair_id && $this->isActive()
            ? $this->inviteLink->role
            : null;
    }

    public function actorType(): string
    {
        return 'guest';
    }

    public function actorKey(): string
    {
        return $this->id;
    }

    public function actorName(): string
    {
        return __('guests.actor_name', ['name' => $this->display_name]);
    }
}

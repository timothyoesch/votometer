<?php

namespace App\Models;

use App\Agreements\Acceptances;
use App\Agreements\Agreement;
use App\Contracts\Actor;
use App\Enums\WorkspaceRole;
use App\Models\Concerns\HasIntegerRouteKey;
use App\Notifications\VerifyEmailAddress;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $organisation_id
 * @property bool $is_super_admin
 * @property CarbonImmutable|null $deactivated_at
 * @property string|null $current_workspace_id
 * @property CarbonImmutable|null $email_verified_at
 * @property CarbonImmutable|null $activated_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property CarbonImmutable|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Organisation|null $organisation
 * @property-read Collection<int, Workspace> $workspaces
 * @property-read WorkspaceMembership $membership
 */
#[Fillable(['name', 'email', 'password', 'organisation_id'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'current_workspace_id'])]
class User extends Authenticatable implements Actor, FilamentUser, MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasIntegerRouteKey, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'activated_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'is_super_admin' => 'boolean',
            'deactivated_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Organisation, $this>
     */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /**
     * @return BelongsToMany<Workspace, $this, WorkspaceMembership, 'membership'>
     */
    public function workspaces(): BelongsToMany
    {
        return $this->belongsToMany(Workspace::class, 'workspace_user')
            ->using(WorkspaceMembership::class)
            ->as('membership')
            ->withPivot(['id', 'role', 'joined_at']);
    }

    public function roleIn(Workspace $workspace): ?WorkspaceRole
    {
        $role = $this->workspaces()->whereKey($workspace->getKey())->value('role');

        return $role === null ? null : WorkspaceRole::from($role);
    }

    public function isMemberOf(Workspace $workspace): bool
    {
        return $this->roleIn($workspace) !== null;
    }

    public function ownsAnyWorkspace(): bool
    {
        return $this->workspaces()->wherePivot('role', WorkspaceRole::Owner->value)->exists();
    }

    public function isDeactivated(): bool
    {
        return $this->deactivated_at !== null;
    }

    /**
     * Used at least once: signed in or set a password of their own (D-093).
     */
    public function isActivated(): bool
    {
        return $this->activated_at !== null;
    }

    /**
     * Records the first use. Copied activation links stop working.
     */
    public function markActivated(): void
    {
        if ($this->activated_at === null) {
            $this->forceFill(['activated_at' => now()])->save();
        }

        DB::table((string) config('auth.passwords.activation.table'))->where('email', $this->email)->delete();
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailAddress);
    }

    public function hasConfirmedTwoFactor(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    /**
     * Owners and super admins must use 2FA (PLAN.md §8).
     */
    public function requiresTwoFactor(): bool
    {
        return $this->is_super_admin || $this->ownsAnyWorkspace();
    }

    /**
     * Kreise of all workspaces, without the workspace scope.
     *
     * @return BelongsToMany<Circle, $this>
     */
    public function circles(): BelongsToMany
    {
        return $this->belongsToMany(Circle::class)->withoutGlobalScopes();
    }

    /**
     * What Kommission content needs besides a Kreis: the current
     * Kommissions-Vereinbarung and two-factor login. Owners are not exempt,
     * and `votometer.require_two_factor` does not switch it off (D-090, D-102).
     */
    public function hasCommitteeAccess(): bool
    {
        return $this->hasConfirmedTwoFactor() && Acceptances::hasAccepted($this, Agreement::Committee);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_super_admin && ! $this->isDeactivated();
    }

    public function actorType(): string
    {
        return 'user';
    }

    public function actorKey(): string
    {
        return (string) $this->getKey();
    }

    public function actorName(): string
    {
        return $this->name;
    }
}

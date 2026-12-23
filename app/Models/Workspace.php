<?php

namespace App\Models;

use App\Enums\WorkspaceRole;
use Carbon\CarbonImmutable;
use Database\Factories\WorkspaceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * The unit of collaboration and data isolation («Arbeitsbereich» / «Allianz»).
 *
 * @property string $id
 * @property string $name
 * @property string $slug
 * @property bool $committee_work Kommissionsarbeit with Kreise (D-102).
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deletion_requested_at Locked for deletion (D-111).
 * @property int|null $deletion_requested_by
 * @property-read Collection<int, User> $members
 * @property-read Collection<int, WorkspaceInvitation> $invitations
 * @property-read WorkspaceMembership $membership
 */
#[Fillable(['name', 'slug', 'created_by', 'committee_work'])]
class Workspace extends Model
{
    /** @use HasFactory<WorkspaceFactory> */
    use HasFactory, HasUuids;

    protected function casts(): array
    {
        return ['committee_work' => 'boolean', 'deletion_requested_at' => 'immutable_datetime'];
    }

    /**
     * Locked for deletion (D-111): nobody works in it any more.
     */
    public function isLocked(): bool
    {
        return $this->deletion_requested_at !== null;
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('deletion_requested_at'));
    }

    protected static function booted(): void
    {
        static::creating(function (Workspace $workspace): void {
            if (blank($workspace->slug)) {
                $workspace->slug = static::uniqueSlug($workspace->name);
            }
        });
    }

    /**
     * Slugs appear in URLs: /w/{slug}/… They are created once and don't change on rename.
     */
    public static function uniqueSlug(string $name): string
    {
        $base = Str::slug($name, language: 'de') ?: 'arbeitsbereich';
        $base = Str::limit($base, 60, '');
        $slug = $base;
        $i = 2;

        while (static::query()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @return BelongsToMany<User, $this, WorkspaceMembership, 'membership'>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'workspace_user')
            ->using(WorkspaceMembership::class)
            ->as('membership')
            ->withPivot(['id', 'role', 'joined_at']);
    }

    /**
     * @return HasMany<Affair, $this>
     */
    public function affairs(): HasMany
    {
        return $this->hasMany(Affair::class);
    }

    /**
     * @return HasMany<WorkspaceExport, $this>
     */
    public function exports(): HasMany
    {
        return $this->hasMany(WorkspaceExport::class);
    }

    /**
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /**
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /**
     * @return HasMany<Label, $this>
     */
    public function labels(): HasMany
    {
        return $this->hasMany(Label::class)->orderBy('name');
    }

    /**
     * Without the workspace scope: also when this is not the current workspace.
     *
     * @return HasMany<Circle, $this>
     */
    public function circles(): HasMany
    {
        return $this->hasMany(Circle::class)->withoutGlobalScopes()->orderBy('name');
    }

    /**
     * @return HasMany<WorkspaceInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(WorkspaceInvitation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function addMember(User $user, WorkspaceRole $role): void
    {
        $this->members()->syncWithoutDetaching([
            $user->getKey() => ['role' => $role->value, 'joined_at' => now()],
        ]);
    }

    public function roleOf(User $user): ?WorkspaceRole
    {
        $role = $this->members()->whereKey($user->getKey())->value('role');

        return $role === null ? null : WorkspaceRole::from($role);
    }

    public function ownerCount(): int
    {
        return $this->members()->wherePivot('role', WorkspaceRole::Owner->value)->count();
    }
}

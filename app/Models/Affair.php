<?php

namespace App\Models;

use App\Enums\VoteStatus;
use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\Trashable;
use App\Models\Parliament\BusinessType;
use App\Models\Parliament\OfficialAffair;
use App\Models\Parliament\Topic;
use Carbon\CarbonImmutable;
use Database\Factories\AffairFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An affair (Geschäft) tracked by a workspace: imported from parliament
 * (official_affair_id set) or entered by hand.
 *
 * For imported affairs, title, type, status and dates come from the official
 * affair and are refreshed on every re-sync; labels, documents (with the Briefing) and
 * votes belong to the workspace (D-042).
 *
 * @property string $id
 * @property string $workspace_id
 * @property int|null $official_affair_id
 * @property string|null $short_number
 * @property string $title
 * @property int|null $business_type_id
 * @property string|null $status
 * @property CarbonImmutable|null $status_date
 * @property CarbonImmutable|null $submission_date
 * @property string|null $summary Replaced by the Briefing (D-098); dropped in Phase 15.
 * @property array<string, mixed>|null $extra
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read OfficialAffair|null $officialAffair
 * @property-read BusinessType|null $businessType
 * @property int|null $deleted_by Who put it into the trash (D-111).
 */
class Affair extends Model
{
    /** @use HasFactory<AffairFactory> */
    use BelongsToWorkspace, HasFactory, HasUuids, Trashable;

    protected $fillable = ['title', 'business_type_id', 'status', 'status_date', 'submission_date'];

    protected function casts(): array
    {
        return [
            'status_date' => 'immutable_date',
            'submission_date' => 'immutable_date',
            'extra' => 'array',
        ];
    }

    public function isImported(): bool
    {
        return $this->official_affair_id !== null;
    }

    /**
     * @return BelongsTo<OfficialAffair, $this>
     */
    public function officialAffair(): BelongsTo
    {
        return $this->belongsTo(OfficialAffair::class);
    }

    /**
     * @return BelongsTo<BusinessType, $this>
     */
    public function businessType(): BelongsTo
    {
        return $this->belongsTo(BusinessType::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsToMany<Topic, $this>
     */
    public function topics(): BelongsToMany
    {
        return $this->belongsToMany(Topic::class);
    }

    /**
     * @return BelongsToMany<Label, $this>
     */
    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(Label::class);
    }

    /**
     * @return HasMany<AffairDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(AffairDocument::class);
    }

    /**
     * @return HasMany<Vote, $this>
     */
    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class)->orderBy('position')->orderBy('created_at');
    }

    /**
     * @return HasMany<Result, $this>
     */
    public function results(): HasMany
    {
        return $this->hasMany(Result::class);
    }

    /**
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /**
     * @return HasMany<InviteLink, $this>
     */
    public function inviteLinks(): HasMany
    {
        return $this->hasMany(InviteLink::class);
    }

    /**
     * @return HasMany<Guest, $this>
     */
    public function guests(): HasMany
    {
        return $this->hasMany(Guest::class);
    }

    /**
     * Adds `next_vote_id`: the next planned vote (today or later). A subquery,
     * because ofMany() needs min/max on the key, which PostgreSQL lacks for UUIDs.
     *
     * @param  Builder<Affair>  $query
     */
    public function scopeWithNextVoteId(Builder $query): void
    {
        // Kommissions-Entscheide stay out of the lists (D-103).
        $query->addSelect(['next_vote_id' => Vote::query()->outsideCommittees()
            ->select('votes.id')
            ->whereColumn('votes.affair_id', 'affairs.id')
            ->whereIn('votes.status', VoteStatus::openValues())
            ->whereDate('planned_date', '>=', CarbonImmutable::today())
            ->orderBy('planned_date')
            ->orderBy('created_at')
            ->limit(1)]);
    }

    /**
     * Link to the affair in Curia Vista.
     */
    public function curiaVistaUrl(): ?string
    {
        $id = $this->officialAffair?->parl_business_id;

        return $id === null ? null : "https://www.parlament.ch/de/ratsbetrieb/suche-curia-vista/geschaeft?AffairId={$id}";
    }
}

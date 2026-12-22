<?php

namespace App\Models\Parliament;

use App\Models\Concerns\HasIntegerRouteKey;
use Carbon\CarbonImmutable;
use Database\Factories\Parliament\PersonFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A member (or former member) of the National Council or Council of States.
 *
 * @property int $id
 * @property int $person_number Stable key across all OData entities.
 * @property int|null $person_id_code Key for portraits.
 * @property int|null $lobbywatch_id Lobbywatch's `parlamentarier.id` (D-100).
 * @property string $first_name
 * @property string $last_name
 * @property string|null $official_name
 * @property string|null $gender
 * @property CarbonImmutable|null $birth_date
 * @property CarbonImmutable|null $death_date
 * @property string|null $language
 * @property string|null $language_source odata|openparldata|canton|admin (D-048)
 * @property string|null $portrait_path
 * @property CarbonImmutable|null $portrait_synced_at
 * @property array<string, mixed>|null $raw
 * @property CarbonImmutable|null $synced_at
 * @property-read string $full_name
 * @property-read string|null $portrait_source_url
 * @property-read string $biography_url
 * @property-read string $lobbywatch_url
 * @property-read CouncilMembership|null $currentCouncilMembership
 * @property-read ParlGroupMembership|null $currentParlGroupMembership
 * @property-read PartyMembership|null $currentPartyMembership
 */
class Person extends Model
{
    /** @use HasFactory<PersonFactory> */
    use HasFactory, HasIntegerRouteKey;

    protected $table = 'people';

    protected $guarded = [];

    protected $hidden = ['raw'];

    protected function casts(): array
    {
        return [
            'birth_date' => 'immutable_date',
            'death_date' => 'immutable_date',
            'portrait_synced_at' => 'immutable_datetime',
            'synced_at' => 'immutable_datetime',
            'raw' => 'array',
        ];
    }

    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    /**
     * The original image on parlament.ch, linked from the «© ParlCH» credit (D-019).
     */
    public function getPortraitSourceUrlAttribute(): ?string
    {
        if ($this->person_id_code === null) {
            return null;
        }

        return str_replace('{id}', (string) $this->person_id_code, (string) config('votometer.parliament.portrait_url'));
    }

    /**
     * The biography on parlament.ch, with the register of interests (D-100).
     */
    public function getBiographyUrlAttribute(): string
    {
        return str_replace('{id}', (string) $this->person_number, (string) config('votometer.parliament.biography_url'));
    }

    /**
     * The Lobbywatch profile, or a search by name for members Lobbywatch
     * does not list yet (D-100).
     */
    public function getLobbywatchUrlAttribute(): string
    {
        if ($this->lobbywatch_id !== null) {
            return str_replace('{id}', (string) $this->lobbywatch_id, (string) config('votometer.parliament.lobbywatch.profile_url'));
        }

        return str_replace('{term}', rawurlencode($this->full_name), (string) config('votometer.parliament.lobbywatch.search_url'));
    }

    /**
     * Interessenbindungen, in the register's order (D-100).
     *
     * @return HasMany<PersonInterest, $this>
     */
    public function interests(): HasMany
    {
        return $this->hasMany(PersonInterest::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<CouncilMembership, $this>
     */
    public function councilMemberships(): HasMany
    {
        return $this->hasMany(CouncilMembership::class)->orderByDesc('start_date');
    }

    /**
     * Seat history (D-097).
     *
     * @return HasMany<SeatAssignment, $this>
     */
    public function seatAssignments(): HasMany
    {
        return $this->hasMany(SeatAssignment::class)->orderByDesc('start_date');
    }

    /**
     * Today's mandate (NR or SR), if any.
     *
     * @return HasOne<CouncilMembership, $this>
     */
    public function currentCouncilMembership(): HasOne
    {
        return $this->currentOf(CouncilMembership::class);
    }

    /**
     * @return HasOne<ParlGroupMembership, $this>
     */
    public function currentParlGroupMembership(): HasOne
    {
        return $this->currentOf(ParlGroupMembership::class);
    }

    /**
     * @return HasOne<PartyMembership, $this>
     */
    public function currentPartyMembership(): HasOne
    {
        return $this->currentOf(PartyMembership::class);
    }

    /**
     * The row of a dated relation that is valid today (latest start wins).
     *
     * @template TRelated of Model
     *
     * @param  class-string<TRelated>  $related
     * @return HasOne<TRelated, $this>
     */
    private function currentOf(string $related): HasOne
    {
        $today = CarbonImmutable::today()->toDateString();

        return $this->hasOne($related)->ofMany(
            ['start_date' => 'max', 'id' => 'max'],
            fn (Builder $query) => $query->where('start_date', '<=', $today)
                ->where(fn (Builder $q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $today)),
        );
    }

    /**
     * @return HasMany<ParlGroupMembership, $this>
     */
    public function parlGroupMemberships(): HasMany
    {
        return $this->hasMany(ParlGroupMembership::class)->orderByDesc('start_date');
    }

    /**
     * @return HasMany<PartyMembership, $this>
     */
    public function partyMemberships(): HasMany
    {
        return $this->hasMany(PartyMembership::class)->orderByDesc('start_date');
    }

    /**
     * @return HasMany<CommitteeMembership, $this>
     */
    public function committeeMemberships(): HasMany
    {
        return $this->hasMany(CommitteeMembership::class)->orderByDesc('start_date');
    }
}

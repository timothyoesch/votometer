<?php

namespace App\Models\Parliament;

use App\Enums\Council;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An affair (Geschäft) as published by parliament. Imported in Phase 3.
 *
 * @property int $id
 * @property int $parl_business_id
 * @property string $short_number
 * @property string $title_de
 * @property string|null $title_fr
 * @property int|null $business_type_id
 * @property string|null $category
 * @property string|null $status
 * @property CarbonImmutable|null $status_date
 * @property CarbonImmutable|null $submission_date
 * @property string|null $submitted_by
 * @property Council|null $submission_council
 * @property Council|null $first_council
 * @property string|null $responsible_department
 * @property string|null $submitted_text sanitised HTML (D-061)
 * @property string|null $reason_text
 * @property string|null $federal_council_response_text
 * @property string|null $federal_council_proposal_text
 * @property CarbonImmutable|null $federal_council_proposal_date
 * @property string|null $initial_situation
 * @property array<string, mixed>|null $raw
 * @property CarbonImmutable|null $synced_at
 * @property CarbonImmutable $created_at
 */
class OfficialAffair extends Model
{
    protected $guarded = [];

    protected $hidden = ['raw'];

    protected function casts(): array
    {
        return [
            'status_date' => 'immutable_date',
            'submission_date' => 'immutable_date',
            'federal_council_proposal_date' => 'immutable_date',
            'submission_council' => Council::class,
            'first_council' => Council::class,
            'raw' => 'array',
            'synced_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<BusinessType, $this>
     */
    public function businessType(): BelongsTo
    {
        return $this->belongsTo(BusinessType::class);
    }

    /**
     * @return BelongsToMany<Topic, $this>
     */
    public function topics(): BelongsToMany
    {
        return $this->belongsToMany(Topic::class);
    }

    /**
     * @return HasMany<OfficialBill, $this>
     */
    public function bills(): HasMany
    {
        return $this->hasMany(OfficialBill::class)->orderBy('bill_number');
    }

    /**
     * @return HasMany<OfficialAffairRelation, $this>
     */
    public function relations(): HasMany
    {
        return $this->hasMany(OfficialAffairRelation::class);
    }

    /**
     * @return HasMany<Rapporteur, $this>
     */
    public function rapporteurs(): HasMany
    {
        return $this->hasMany(Rapporteur::class);
    }

    /**
     * @return HasMany<OfficialVote, $this>
     */
    public function votes(): HasMany
    {
        return $this->hasMany(OfficialVote::class);
    }

    /**
     * @return HasMany<OfficialResolution, $this>
     */
    public function resolutions(): HasMany
    {
        return $this->hasMany(OfficialResolution::class);
    }

    /**
     * @return HasMany<OfficialChange, $this>
     */
    public function changes(): HasMany
    {
        return $this->hasMany(OfficialChange::class);
    }
}

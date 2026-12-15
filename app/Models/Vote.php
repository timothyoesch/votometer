<?php

namespace App\Models;

use App\Enums\Council;
use App\Enums\MajorityRule;
use App\Enums\OurPosition;
use App\Enums\VoteKind;
use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Parliament\OfficialBill;
use App\Models\Parliament\OfficialVote;
use Carbon\CarbonImmutable;
use Database\Factories\VoteFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A planned vote in one council, e.g. «Gesamtabstimmung NR».
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $affair_id
 * @property Council $council
 * @property string $title
 * @property string|null $description
 * @property int|null $official_bill_id
 * @property VoteKind $kind
 * @property CarbonImmutable|null $planned_date
 * @property CarbonImmutable $roster_date Members on this day make up the roster (PLAN.md §3.2).
 * @property OurPosition $our_position
 * @property MajorityRule $majority_rule
 * @property int|null $official_vote_id
 * @property int $position
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Affair $affair
 * @property-read OfficialBill|null $officialBill
 * @property-read OfficialVote|null $officialVote
 */
class Vote extends Model
{
    /** @use HasFactory<VoteFactory> */
    use BelongsToWorkspace, HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'council', 'title', 'description', 'official_bill_id', 'kind', 'planned_date',
        'roster_date', 'our_position', 'majority_rule', 'position',
    ];

    protected function casts(): array
    {
        return [
            'council' => Council::class,
            'kind' => VoteKind::class,
            'our_position' => OurPosition::class,
            'majority_rule' => MajorityRule::class,
            'planned_date' => 'immutable_date',
            'roster_date' => 'immutable_date',
        ];
    }

    /**
     * Default roster day: the planned date, else today (PLAN.md §3.2).
     */
    public static function defaultRosterDate(?string $plannedDate): string
    {
        return $plannedDate ?? CarbonImmutable::today()->toDateString();
    }

    /**
     * @return BelongsTo<Affair, $this>
     */
    public function affair(): BelongsTo
    {
        return $this->belongsTo(Affair::class);
    }

    /**
     * @return BelongsTo<OfficialBill, $this>
     */
    public function officialBill(): BelongsTo
    {
        return $this->belongsTo(OfficialBill::class);
    }

    /**
     * @return HasMany<Scenario, $this>
     */
    public function scenarios(): HasMany
    {
        return $this->hasMany(Scenario::class);
    }

    /**
     * @return HasOne<Scenario, $this>
     */
    public function mainScenario(): HasOne
    {
        return $this->hasOne(Scenario::class)->where('is_main', true);
    }

    /**
     * @return BelongsTo<OfficialVote, $this>
     */
    public function officialVote(): BelongsTo
    {
        return $this->belongsTo(OfficialVote::class);
    }
}

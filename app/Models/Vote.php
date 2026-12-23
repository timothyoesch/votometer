<?php

namespace App\Models;

use App\Enums\Council;
use App\Enums\MajorityRule;
use App\Enums\OurPosition;
use App\Enums\VoteKind;
use App\Enums\VoteStatus;
use App\Enums\VoteType;
use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasCommitteeVisibility;
use App\Models\Concerns\Trashable;
use App\Models\Parliament\Committee;
use App\Models\Parliament\OfficialBill;
use App\Models\Parliament\Person;
use Carbon\CarbonImmutable;
use Database\Factories\VoteFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * An Entscheid (D-088): an Abstimmung or an Antrag, decided by a council,
 * from Phase 9 on also by a Kommission. E.g. «Gesamtabstimmung NR».
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $affair_id
 * @property Council $council
 * @property int|null $committee_id Kommission that decides (Phase 9); null: the council.
 * @property VoteType $type
 * @property VoteStatus $status
 * @property int|null $author_person_id Antrag: who submitted it.
 * @property CarbonImmutable|null $submitted_on Antrag: when.
 * @property array<string, mixed>|null $text_json Antrag: its text (rich text, D-055).
 * @property string|null $text_html
 * @property string $title
 * @property string|null $description
 * @property int|null $official_bill_id
 * @property VoteKind $kind
 * @property CarbonImmutable|null $planned_date
 * @property CarbonImmutable $roster_date Members on this day make up the roster (PLAN.md §3.2).
 * @property OurPosition $our_position
 * @property MajorityRule $majority_rule
 * @property string|null $result_id
 * @property int|null $presiding_person_id Kommission: who presides, if not the chair (D-106).
 * @property int|null $committee_yes Kommission: official totals only (D-106).
 * @property int|null $committee_no
 * @property int|null $committee_abstain
 * @property string|null $committee_outcome accepted|rejected
 * @property int $position
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Affair $affair
 * @property-read OfficialBill|null $officialBill
 * @property-read Person|null $author
 * @property-read Committee|null $committee
 * @property-read Result|null $result
 * @property-read Collection<int, VoteSubstitution> $substitutions
 * @property int|null $deleted_by Who put it into the trash (D-111).
 */
class Vote extends Model
{
    /** @use HasFactory<VoteFactory> */
    use BelongsToWorkspace, HasCommitteeVisibility, HasFactory, HasUuids, Trashable;

    protected $fillable = [
        'council', 'type', 'status', 'author_person_id', 'submitted_on', 'title', 'description',
        'official_bill_id', 'kind', 'planned_date', 'roster_date', 'our_position', 'majority_rule', 'position',
    ];

    /** Kinds that only exist after a Kommission prepared the Vorlage (D-090). */
    public const array COUNCIL_ONLY_KINDS = [VoteKind::Minderheit, VoteKind::Schluss];

    protected $attributes = [
        'type' => 'abstimmung',
        'status' => 'geplant',
    ];

    protected static function booted(): void
    {
        static::saving(function (Vote $vote) {
            // A linked result means the Entscheid was taken (D-101, D-106).
            if ($vote->hasResult()) {
                $vote->status = VoteStatus::Entschieden;
            }

            $vote->assertConsistent();
        });
    }

    /**
     * Rules that hold whoever saves (D-101). Forms validate them with
     * readable messages first.
     */
    public function assertConsistent(): void
    {
        if (! in_array($this->status, $this->type->statuses(), true)) {
            throw new LogicException("Status {$this->status->value} is not allowed for type {$this->type->value}.");
        }

        if ($this->type !== VoteType::Antrag && ($this->author_person_id !== null || $this->submitted_on !== null || $this->text_json !== null)) {
            throw new LogicException('Only an Antrag has an author, a submission date and a text.');
        }

        if ($this->committee_id !== null) {
            $committee = Committee::query()->find($this->committee_id);

            if ($committee === null || $committee->council !== $this->council) {
                throw new LogicException('The Kommission must belong to the council of the Entscheid.');
            }

            if (in_array($this->kind, self::COUNCIL_ONLY_KINDS, true)) {
                throw new LogicException('Minderheitsantrag and Schlussabstimmung are decided by a council.');
            }

            if ($this->result_id !== null) {
                throw new LogicException('A Kommissions-Entscheid has no roll call.');
            }
        } elseif ($this->committee_outcome !== null || $this->presiding_person_id !== null) {
            throw new LogicException('Only a Kommissions-Entscheid has official totals and a presiding member of its own.');
        }
    }

    protected function casts(): array
    {
        return [
            'council' => Council::class,
            'type' => VoteType::class,
            'status' => VoteStatus::class,
            'kind' => VoteKind::class,
            'submitted_on' => 'immutable_date',
            'text_json' => 'array',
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
     * @return BelongsTo<Person, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'author_person_id');
    }

    /**
     * @return BelongsTo<Committee, $this>
     */
    public function committee(): BelongsTo
    {
        return $this->belongsTo(Committee::class);
    }

    /** Decided by a Kommission: Kommission content (D-103). */
    public function isCommitteeDecided(): bool
    {
        return $this->committee_id !== null;
    }

    public function isAntrag(): bool
    {
        return $this->type === VoteType::Antrag;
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
     * The official result this vote is compared with.
     *
     * @return BelongsTo<Result, $this>
     */
    public function result(): BelongsTo
    {
        return $this->belongsTo(Result::class);
    }

    /**
     * With a result, the vote and its scenarios are frozen (D-076).
     */
    public function hasResult(): bool
    {
        return $this->result_id !== null || $this->committee_outcome !== null;
    }

    /**
     * @return HasMany<VoteSubstitution, $this>
     */
    public function substitutions(): HasMany
    {
        return $this->hasMany(VoteSubstitution::class);
    }
}

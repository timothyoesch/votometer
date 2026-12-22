<?php

namespace App\Models\Parliament;

use App\Parliament\Lobbywatch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One of a member's ties as Lobbywatch.ch records and classifies it (D-100).
 * Global data, replaced by the nightly sync. CC BY-SA 4.0.
 *
 * @property int $id
 * @property int $lobbywatch_id
 * @property int $person_id
 * @property string $organisation
 * @property string|null $legal_form
 * @property string|null $kind Lobbywatch code, e.g. «vorstand»
 * @property string|null $function Lobbywatch code, e.g. «praesident»
 * @property string|null $description
 * @property string|null $lobby_group
 * @property string|null $branch
 * @property string|null $effectiveness tief | mittel | hoch
 * @property int|null $compensation CHF per year; 0 unpaid, 1 paid (amount unknown)
 * @property CarbonImmutable|null $date_from
 * @property-read Person $person
 */
class LobbywatchInterest extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'compensation' => 'integer',
            'date_from' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<Person, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function role(): ?string
    {
        return Lobbywatch::role($this->kind, $this->function);
    }
}

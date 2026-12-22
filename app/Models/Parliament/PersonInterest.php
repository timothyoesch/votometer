<?php

namespace App\Models\Parliament;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One of a member's Interessenbindungen, from the parliament's register
 * (OData `PersonInterest`, D-100). Global data, replaced by the nightly sync.
 *
 * @property int $id
 * @property string $parl_id
 * @property int $person_id
 * @property string $organisation
 * @property string|null $legal_form e.g. «Verein», «Aktiengesellschaft»
 * @property string|null $body e.g. «Vorstand», «Verwaltungsrat»
 * @property string|null $function e.g. «Mitglied», «Präsident(in)»
 * @property bool $paid
 * @property CarbonImmutable|null $date_from
 * @property int $sort_order
 * @property string|null $agency
 * @property CarbonImmutable|null $updated_at
 * @property-read Person $person
 */
class PersonInterest extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'paid' => 'boolean',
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

    /**
     * «Vorstand, Präsident(in)»: the body and the function, without the
     * register's «Keine Angaben».
     */
    public function role(): ?string
    {
        $parts = array_filter([$this->body, $this->function], fn (?string $part) => $part !== null && $part !== 'Keine Angaben');

        return $parts === [] ? null : implode(', ', $parts);
    }
}

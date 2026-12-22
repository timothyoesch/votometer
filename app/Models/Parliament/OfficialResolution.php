<?php

namespace App\Models\Parliament;

use App\Enums\Council;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A decision (Beschluss) of a council or committee on a bill, from OData
 * `Resolution`, e.g. «Folge geben (Erstrat)» or «Zustimmung» (D-094).
 *
 * @property int $id
 * @property string $parl_id
 * @property int $official_affair_id
 * @property int|null $official_bill_id
 * @property CarbonImmutable $resolution_date
 * @property Council|null $council
 * @property string|null $committee
 * @property string|null $text
 * @property array<string, mixed>|null $raw
 */
class OfficialResolution extends Model
{
    protected $guarded = [];

    protected $hidden = ['raw'];

    protected function casts(): array
    {
        return [
            'resolution_date' => 'immutable_date',
            'council' => Council::class,
            'raw' => 'array',
        ];
    }

    /**
     * @return BelongsTo<OfficialBill, $this>
     */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(OfficialBill::class, 'official_bill_id');
    }

    /**
     * «NR», «WBK-N»: who decided.
     */
    public function body(): ?string
    {
        return $this->committee ?? $this->council?->value;
    }
}

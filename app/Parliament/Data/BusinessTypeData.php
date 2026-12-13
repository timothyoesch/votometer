<?php

namespace App\Parliament\Data;

use App\Parliament\ODataClient as O;
use Spatie\LaravelData\Data;

class BusinessTypeData extends Data
{
    public function __construct(
        public int $parlId,
        public string $nameDe,
        public ?string $nameFr,
        public ?string $abbreviationDe,
        public ?string $abbreviationFr,
    ) {}

    /**
     * @param  array<string, mixed>  $de
     * @param  array<string, mixed>|null  $fr
     */
    public static function fromOData(array $de, ?array $fr = null): self
    {
        return new self(
            parlId: (int) $de['ID'],
            nameDe: (string) O::text($de['BusinessTypeName']),
            nameFr: O::text($fr['BusinessTypeName'] ?? null),
            abbreviationDe: O::text($de['BusinessTypeAbbreviation'] ?? null),
            abbreviationFr: O::text($fr['BusinessTypeAbbreviation'] ?? null),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toRow(): array
    {
        return [
            'parl_id' => $this->parlId,
            'name_de' => $this->nameDe,
            'name_fr' => $this->nameFr,
            'abbreviation_de' => $this->abbreviationDe,
            'abbreviation_fr' => $this->abbreviationFr,
        ];
    }
}

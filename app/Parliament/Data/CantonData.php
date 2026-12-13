<?php

namespace App\Parliament\Data;

use App\Parliament\ODataClient as O;
use Spatie\LaravelData\Data;

class CantonData extends Data
{
    public function __construct(
        public int $parlNumber,
        public string $abbreviation,
        public string $nameDe,
        public ?string $nameFr,
    ) {}

    /**
     * @param  array<string, mixed>  $de
     * @param  array<string, mixed>|null  $fr
     */
    public static function fromOData(array $de, ?array $fr = null): self
    {
        return new self(
            parlNumber: (int) $de['CantonNumber'],
            abbreviation: (string) O::text($de['CantonAbbreviation']),
            nameDe: (string) O::text($de['CantonName']),
            nameFr: O::text($fr['CantonName'] ?? null),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toRow(): array
    {
        return [
            'parl_number' => $this->parlNumber,
            'abbreviation' => $this->abbreviation,
            'name_de' => $this->nameDe,
            'name_fr' => $this->nameFr,
        ];
    }
}

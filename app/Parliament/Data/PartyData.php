<?php

namespace App\Parliament\Data;

use App\Parliament\ODataClient as O;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

class PartyData extends Data
{
    public function __construct(
        public int $parlNumber,
        public ?string $abbreviation,
        public string $nameDe,
        public ?string $nameFr,
        public ?CarbonImmutable $startDate,
        public ?CarbonImmutable $endDate,
    ) {}

    /**
     * @param  array<string, mixed>  $de
     * @param  array<string, mixed>|null  $fr
     */
    public static function fromOData(array $de, ?array $fr = null): self
    {
        return new self(
            parlNumber: (int) $de['PartyNumber'],
            abbreviation: O::text($de['PartyAbbreviation'] ?? null),
            nameDe: (string) O::text($de['PartyName']),
            nameFr: O::text($fr['PartyName'] ?? null),
            startDate: O::date($de['StartDate'] ?? null),
            endDate: O::date($de['EndDate'] ?? null),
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
            'start_date' => $this->startDate?->toDateString(),
            'end_date' => $this->endDate?->toDateString(),
        ];
    }
}

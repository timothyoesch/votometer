<?php

namespace App\Parliament\Data;

use App\Models\Parliament\ParlGroup;
use App\Parliament\ODataClient as O;
use Spatie\LaravelData\Data;

class ParlGroupData extends Data
{
    public function __construct(
        public int $parlNumber,
        public string $code,
        public string $abbreviation,
        public string $nameDe,
        public ?string $nameFr,
        public ?string $colorHex,
        public bool $active,
    ) {}

    /**
     * @param  array<string, mixed>  $de
     * @param  array<string, mixed>|null  $fr
     */
    public static function fromOData(array $de, ?array $fr = null): self
    {
        $code = (string) O::text($de['ParlGroupCode']);

        return new self(
            parlNumber: (int) $de['ParlGroupNumber'],
            code: $code,
            abbreviation: O::text($de['ParlGroupAbbreviation'] ?? null) ?? $code,
            nameDe: (string) O::text($de['ParlGroupName']),
            nameFr: O::text($fr['ParlGroupName'] ?? null),
            colorHex: ParlGroup::normalizeColor(O::text($de['ParlGroupColour'] ?? null)),
            active: (bool) ($de['IsActive'] ?? false),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toRow(): array
    {
        return [
            'parl_number' => $this->parlNumber,
            'code' => $this->code,
            'abbreviation' => $this->abbreviation,
            'name_de' => $this->nameDe,
            'name_fr' => $this->nameFr,
            'color_hex' => $this->colorHex,
            'active' => $this->active,
        ];
    }
}

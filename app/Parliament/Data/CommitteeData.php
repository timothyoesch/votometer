<?php

namespace App\Parliament\Data;

use App\Enums\Council;
use App\Parliament\ODataClient as O;
use Spatie\LaravelData\Data;

class CommitteeData extends Data
{
    public function __construct(
        public int $parlNumber,
        public ?string $abbreviation,
        public string $nameDe,
        public ?string $nameFr,
        public ?Council $council,
        public ?string $type,
        public bool $isSubcommittee = false,
        public ?int $mainCommitteeNumber = null,
    ) {}

    /**
     * @param  array<string, mixed>  $de
     * @param  array<string, mixed>|null  $fr
     */
    public static function fromOData(array $de, ?array $fr = null): self
    {
        return new self(
            parlNumber: (int) $de['CommitteeNumber'],
            // `Abbreviation` is empty for most committees, `Abbreviation1` («WAK-N») is not (D-097).
            abbreviation: O::text($de['Abbreviation1'] ?? null) ?? O::text($de['Abbreviation'] ?? null),
            nameDe: (string) O::text($de['CommitteeName']),
            nameFr: O::text($fr['CommitteeName'] ?? null),
            council: Council::fromODataCode($de['Council'] ?? null),
            type: O::text($de['CommitteeTypeName'] ?? null),
            isSubcommittee: ! empty($de['MainCommitteeNumber']),
            mainCommitteeNumber: empty($de['MainCommitteeNumber']) ? null : (int) $de['MainCommitteeNumber'],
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
            'council' => $this->council?->value,
            'type' => $this->type,
            'is_subcommittee' => $this->isSubcommittee,
            'main_committee_number' => $this->mainCommitteeNumber,
        ];
    }
}

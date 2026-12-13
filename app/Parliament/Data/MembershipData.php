<?php

namespace App\Parliament\Data;

use App\Enums\Council;
use App\Parliament\ODataClient as O;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * A dated membership row from one of the OData history entities
 * (council, parl group, party, committee).
 */
class MembershipData extends Data
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $parlId,
        public int $personNumber,
        public ?CarbonImmutable $startDate,
        public ?CarbonImmutable $endDate,
        public ?Council $council = null,
        public ?int $cantonNumber = null,
        public ?int $groupNumber = null,
        public ?int $functionCode = null,
        public ?string $function = null,
        public array $raw = [],
    ) {}

    /**
     * @param  array<string, mixed>  $row
     */
    public static function council(array $row): self
    {
        return new self(
            parlId: (string) $row['ID'],
            personNumber: (int) $row['PersonNumber'],
            startDate: O::date($row['DateJoining'] ?? null),
            endDate: O::date($row['DateLeaving'] ?? null),
            council: Council::fromODataCode($row['Council'] ?? null),
            cantonNumber: isset($row['Canton']) ? (int) $row['Canton'] : null,
            raw: $row,
        );
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public static function parlGroup(array $row): self
    {
        return new self(
            parlId: (string) $row['ID'],
            personNumber: (int) $row['PersonNumber'],
            startDate: O::date($row['DateJoining'] ?? null),
            endDate: O::date($row['DateLeaving'] ?? null),
            groupNumber: isset($row['ParlGroupNumber']) ? (int) $row['ParlGroupNumber'] : null,
            function: O::text($row['ParlGroupFunctionName'] ?? null),
        );
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public static function party(array $row): self
    {
        return new self(
            parlId: (string) $row['ID'],
            personNumber: (int) $row['PersonNumber'],
            startDate: O::date($row['DateJoining'] ?? null),
            endDate: O::date($row['DateLeaving'] ?? null),
            groupNumber: isset($row['PartyNumber']) ? (int) $row['PartyNumber'] : null,
        );
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public static function committee(array $row): self
    {
        return new self(
            parlId: (string) $row['ID'],
            personNumber: (int) $row['PersonNumber'],
            startDate: O::date($row['DateJoining'] ?? null),
            endDate: O::date($row['DateLeaving'] ?? null),
            groupNumber: isset($row['CommitteeNumber']) ? (int) $row['CommitteeNumber'] : null,
            functionCode: isset($row['CommitteeFunction']) ? (int) $row['CommitteeFunction'] : null,
            function: O::text($row['CommitteeFunctionName'] ?? null),
        );
    }
}

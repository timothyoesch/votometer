<?php

namespace App\Parliament\Import;

use App\Enums\Council;
use App\Parliament\ODataClient as O;
use Carbon\CarbonImmutable;

/**
 * One official vote of an affair, as listed by the source, before its
 * votings are imported.
 */
final readonly class OfficialVoteCandidate
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public Council $council,
        public string $source,
        public string $sourceId,
        public ?CarbonImmutable $votedAt,
        public ?int $billNumber,
        public ?string $registrationNumber,
        public ?string $subject,
        public ?string $meaningYes,
        public ?string $meaningNo,
        public array $raw,
    ) {}

    /**
     * National Council: OData `Vote`. VoteEnd is UTC.
     *
     * @param  array<string, mixed>  $row
     */
    public static function fromOData(array $row): self
    {
        return new self(
            Council::NR, 'odata', (string) $row['ID'],
            O::dateTime($row['VoteEnd'] ?? null),
            isset($row['BillNumber']) ? (int) $row['BillNumber'] : null,
            O::text($row['RegistrationNumber'] ?? null),
            O::text($row['Subject'] ?? null),
            O::text($row['MeaningYes'] ?? null),
            O::text($row['MeaningNo'] ?? null),
            $row,
        );
    }

    /**
     * Council of States: OpenParlData `votings`. The times carry no zone; for
     * this council they are Swiss local time (docs/parliament-api.md §5).
     *
     * @param  array<string, mixed>  $row
     */
    public static function fromOpenParlData(array $row): self
    {
        return new self(
            Council::SR, 'openparldata', (string) $row['external_id'],
            isset($row['date']) ? CarbonImmutable::parse((string) $row['date'], 'Europe/Zurich')->setTimezone((string) config('app.timezone')) : null,
            null,
            O::text($row['external_alternative_id'] ?? null),
            O::text($row['title']['de'] ?? null),
            O::text($row['meaning_of_yes']['de'] ?? null),
            O::text($row['meaning_of_no']['de'] ?? null),
            $row,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'source' => $this->source,
            'sourceId' => $this->sourceId,
            'council' => $this->council->value,
            'number' => $this->registrationNumber,
            'votedAt' => $this->votedAt?->toIso8601String(),
            'billNumber' => $this->billNumber,
            'subject' => $this->subject,
            'meaningYes' => $this->meaningYes,
            'meaningNo' => $this->meaningNo,
        ];
    }
}

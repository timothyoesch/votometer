<?php

namespace App\Parliament\Data;

use App\Parliament\ODataClient as O;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

class PersonData extends Data
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public int $personNumber,
        public ?int $personIdCode,
        public string $firstName,
        public string $lastName,
        public ?string $officialName,
        public ?string $gender,
        public ?CarbonImmutable $birthDate,
        public ?CarbonImmutable $deathDate,
        public ?string $language,
        public array $raw,
    ) {}

    /**
     * From an OData `Person` row, or – if a person is missing there – from a
     * `MemberCouncilHistory` row, which carries the same name fields.
     *
     * @param  array<string, mixed>  $row
     */
    public static function fromOData(array $row): self
    {
        return new self(
            personNumber: (int) $row['PersonNumber'],
            personIdCode: isset($row['PersonIdCode']) ? (int) $row['PersonIdCode'] : null,
            firstName: (string) O::text($row['FirstName'] ?? ''),
            lastName: (string) O::text($row['LastName'] ?? ''),
            officialName: O::text($row['OfficialName'] ?? null),
            gender: self::gender($row['GenderAsString'] ?? null),
            birthDate: O::date($row['DateOfBirth'] ?? null),
            deathDate: O::date($row['DateOfDeath'] ?? null),
            language: self::language($row['NativeLanguage'] ?? null),
            raw: $row,
        );
    }

    private static function gender(mixed $value): ?string
    {
        $gender = strtolower((string) O::text($value));

        return in_array($gender, ['m', 'f'], true) ? $gender : null;
    }

    /**
     * OData uses "D", "F", "I", "RM", OpenParlData "de", "d", "fr", … (mostly
     * empty, D-048). The language is set by LanguageSync, not by this DTO.
     */
    public static function language(mixed $value): ?string
    {
        return match (strtoupper((string) O::text($value))) {
            'D', 'DE' => 'de',
            'F', 'FR' => 'fr',
            'I', 'IT' => 'it',
            'RM' => 'rm',
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function toRow(): array
    {
        return [
            'person_number' => $this->personNumber,
            'person_id_code' => $this->personIdCode,
            'first_name' => $this->firstName,
            'last_name' => $this->lastName,
            'official_name' => $this->officialName,
            'gender' => $this->gender,
            'birth_date' => $this->birthDate?->toDateString(),
            'death_date' => $this->deathDate?->toDateString(),
            'raw' => json_encode($this->raw, JSON_THROW_ON_ERROR),
        ];
    }
}

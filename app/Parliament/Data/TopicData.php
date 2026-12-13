<?php

namespace App\Parliament\Data;

use App\Parliament\ODataClient as O;
use Spatie\LaravelData\Data;

class TopicData extends Data
{
    public function __construct(
        public int $parlTagId,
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
            parlTagId: (int) $de['ID'],
            nameDe: (string) O::text($de['TagName']),
            nameFr: O::text($fr['TagName'] ?? null),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toRow(): array
    {
        return ['parl_tag_id' => $this->parlTagId, 'name_de' => $this->nameDe, 'name_fr' => $this->nameFr];
    }
}

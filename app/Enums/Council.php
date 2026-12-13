<?php

namespace App\Enums;

enum Council: string
{
    case NR = 'NR';
    case SR = 'SR';

    /**
     * OData `Council` codes: 1 = NR, 2 = SR (99 Bundesrat, 98 Bundeskanzlei are not councils for us).
     */
    public static function fromODataCode(int|string|null $code): ?self
    {
        return match ((int) $code) {
            1 => self::NR,
            2 => self::SR,
            default => null,
        };
    }

    public function odataCode(): int
    {
        return $this === self::NR ? 1 : 2;
    }

    public function label(): string
    {
        return __("parliament.councils.{$this->value}");
    }

    /**
     * Nominal number of seats (BV Art. 149 and 150).
     */
    public function size(): int
    {
        return (int) config("votometer.parliament.council_sizes.{$this->value}");
    }

    /**
     * Office (Büro) committee whose president presides the council.
     */
    public function bureauCommitteeNumber(): int
    {
        return $this === self::NR ? 1 : 14;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}

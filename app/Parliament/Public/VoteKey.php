<?php

namespace App\Parliament\Public;

use App\Enums\Council;

/**
 * Public key of an official vote (D-109): «nr-31148» for the National
 * Council (OData Vote.ID), «sr-8859» for the Council of States
 * (OpenParlData «Council_2_8859»).
 */
final readonly class VoteKey
{
    public function __construct(public Council $council, public string $number) {}

    public static function parse(string $key): ?self
    {
        if (preg_match('/^(nr|sr)-(\d{1,9})$/', $key, $m) !== 1) {
            return null;
        }

        return new self($m[1] === 'nr' ? Council::NR : Council::SR, $m[2]);
    }

    public static function fromSource(string $source, string $sourceId): ?self
    {
        return match (true) {
            $source === 'odata' && ctype_digit($sourceId) => new self(Council::NR, $sourceId),
            $source === 'openparldata' && preg_match('/^Council_2_(\d+)$/', $sourceId, $m) === 1 => new self(Council::SR, $m[1]),
            default => null,
        };
    }

    public function source(): string
    {
        return $this->council === Council::NR ? 'odata' : 'openparldata';
    }

    public function sourceId(): string
    {
        return $this->council === Council::NR ? $this->number : "Council_2_{$this->number}";
    }

    public function __toString(): string
    {
        return strtolower($this->council->value).'-'.$this->number;
    }
}

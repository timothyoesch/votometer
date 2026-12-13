<?php

namespace App\Tally;

use App\Enums\AssessmentSource;
use App\Enums\Confidence;
use App\Enums\Stance;

/**
 * A requested change for one member. Fields left as "keep" stay unchanged;
 * confidence, source and note can be cleared with null.
 */
final class AssessmentChange
{
    public const KEEP = '__keep__';

    public function __construct(
        public readonly int $personId,
        public readonly ?Stance $stance = null,
        public readonly Confidence|string|null $confidence = self::KEEP,
        public readonly AssessmentSource|string|null $source = self::KEEP,
        public readonly ?string $note = self::KEEP,
    ) {}
}

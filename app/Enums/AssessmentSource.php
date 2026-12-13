<?php

namespace App\Enums;

/**
 * Where an assessment comes from (PLAN.md §4.2 assessments.source).
 */
enum AssessmentSource: string
{
    use HasOptions;

    case DirectContact = 'direct_contact';
    case Fraktion = 'fraktion';
    case Indirect = 'indirect';
    case History = 'history';
    case Guess = 'guess';

    public function label(): string
    {
        return __("tally.sources.{$this->value}");
    }
}

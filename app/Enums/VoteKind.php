<?php

namespace App\Enums;

/**
 * What is being voted on (PLAN.md §4.2 votes.kind).
 */
enum VoteKind: string
{
    use HasOptions;

    case Eintreten = 'eintreten';
    case Detail = 'detail';
    case Minderheit = 'minderheit';
    case Gesamt = 'gesamt';
    case Schluss = 'schluss';
    case Other = 'other';

    public function label(): string
    {
        return __("affairs.votes.kinds.{$this->value}");
    }
}

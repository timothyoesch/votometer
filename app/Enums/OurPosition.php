<?php

namespace App\Enums;

/**
 * Which button the coalition wants pressed (PLAN.md §3.4). The meaning of
 * Ja/Nein flips between votes, so it is stored per vote.
 */
enum OurPosition: string
{
    use HasOptions;

    case Yes = 'yes';
    case No = 'no';

    public function label(): string
    {
        return __("affairs.votes.positions.{$this->value}");
    }
}

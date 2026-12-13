<?php

namespace App\Enums;

/**
 * simple: majority of yes + no votes cast.
 * absolute_members: majority of all members (spending brake, BV Art. 159 Abs. 3),
 * the president votes too (Art. 80 ParlG, D-016).
 */
enum MajorityRule: string
{
    use HasOptions;

    case Simple = 'simple';
    case AbsoluteMembers = 'absolute_members';

    public function label(): string
    {
        return __("affairs.votes.majority_rules.{$this->value}");
    }
}

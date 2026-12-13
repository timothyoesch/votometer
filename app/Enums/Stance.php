<?php

namespace App\Enums;

/**
 * What a member is expected to press (PLAN.md §3.4).
 */
enum Stance: string
{
    use HasOptions;

    case Yes = 'yes';
    case LeanYes = 'lean_yes';
    case Abstain = 'abstain';
    case LeanNo = 'lean_no';
    case No = 'no';
    case Absent = 'absent';
    case Unknown = 'unknown';

    public function label(): string
    {
        return __("tally.stances.{$this->value}");
    }

    /**
     * Click order (PLAN.md §6.2): unknown → yes → lean_yes → abstain → lean_no → no → absent → unknown.
     */
    public function next(): self
    {
        return match ($this) {
            self::Unknown => self::Yes,
            self::Yes => self::LeanYes,
            self::LeanYes => self::Abstain,
            self::Abstain => self::LeanNo,
            self::LeanNo => self::No,
            self::No => self::Absent,
            self::Absent => self::Unknown,
        };
    }
}

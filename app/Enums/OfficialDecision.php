<?php

namespace App\Enums;

/**
 * How a member voted in an official vote (docs/parliament-api.md §4.4, D-015).
 */
enum OfficialDecision: string
{
    case Yes = 'yes';
    case No = 'no';
    case Abstain = 'abstain';
    case Present = 'present';
    case Absent = 'absent';
    case Excused = 'excused';
    case President = 'president';
    case Resigned = 'resigned';

    public static function fromODataCode(int $code): self
    {
        return match ($code) {
            1 => self::Yes,
            2 => self::No,
            3 => self::Abstain,
            4 => self::Present,
            5 => self::Absent,
            6 => self::Excused,
            7 => self::President,
            8 => self::Resigned,
            default => throw new \UnexpectedValueException("Unknown OData decision code {$code}."),
        };
    }

    public static function fromOpenParlData(string $vote): self
    {
        return match ($vote) {
            'yes' => self::Yes,
            'no' => self::No,
            'abstention' => self::Abstain,
            'absent' => self::Absent,
            'absent_excused' => self::Excused,
            'abstention_president' => self::President,
            default => throw new \UnexpectedValueException("Unknown OpenParlData vote \"{$vote}\"."),
        };
    }
}

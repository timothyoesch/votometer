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

    /**
     * The stance whose colour and column the decision takes in the views
     * (D-097): not voted, excused and present count as absent; the president
     * who doesn't vote and members who had resigned as not rated. Shared with
     * resources/js/lib/results.ts through tests/Fixtures/tally/decisions.json.
     */
    public function stance(): Stance
    {
        return match ($this) {
            self::Yes => Stance::Yes,
            self::No => Stance::No,
            self::Abstain => Stance::Abstain,
            self::Present, self::Absent, self::Excused => Stance::Absent,
            self::President, self::Resigned => Stance::Unknown,
        };
    }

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

<?php

namespace App\Enums;

/**
 * Where an Entscheid stands (D-101). «Eingereicht» and «Zurückgezogen» only
 * exist for an Antrag. Linking an official result makes it «Entschieden».
 */
enum VoteStatus: string
{
    use HasOptions;

    case Geplant = 'geplant';
    case Eingereicht = 'eingereicht';
    case Entschieden = 'entschieden';
    case Zurueckgezogen = 'zurueckgezogen';

    public function label(): string
    {
        return __("affairs.votes.statuses.{$this->value}");
    }

    /**
     * Still to be decided: counts as the next Entscheid of an affair.
     */
    public function isOpen(): bool
    {
        return $this === self::Geplant || $this === self::Eingereicht;
    }

    /**
     * @return list<string>
     */
    public static function openValues(): array
    {
        return [self::Geplant->value, self::Eingereicht->value];
    }
}

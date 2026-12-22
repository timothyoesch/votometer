<?php

namespace App\Enums;

/**
 * What kind of Entscheid we track (D-088, D-101): a vote we only count, or a
 * proposal someone submits (author, text, submission date).
 */
enum VoteType: string
{
    use HasOptions;

    case Abstimmung = 'abstimmung';
    case Antrag = 'antrag';

    public function label(): string
    {
        return __("affairs.votes.types.{$this->value}");
    }

    /**
     * @return list<VoteStatus>
     */
    public function statuses(): array
    {
        return match ($this) {
            self::Abstimmung => [VoteStatus::Geplant, VoteStatus::Entschieden],
            self::Antrag => VoteStatus::cases(),
        };
    }
}

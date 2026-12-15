<?php

namespace App\Tally;

use App\Enums\OfficialDecision;
use App\Enums\Stance;

/**
 * Expected stance against official decision (docs/tally.md «Comparison with
 * the official result»). Pure and deterministic.
 *
 * - hit: as expected; a leaning counts as its direction
 * - surprise: the opposite vote (Ja expected, Nein cast, or the reverse)
 * - deviation: any other difference, e.g. Ja expected, but absent
 * - open: no expectation («Offen»); not rated
 * - not_rated: the president who doesn't vote, and members who had resigned
 */
class ResultComparison
{
    public const string HIT = 'hit';

    public const string SURPRISE = 'surprise';

    public const string DEVIATION = 'deviation';

    public const string OPEN = 'open';

    public const string NOT_RATED = 'not_rated';

    public static function match(Stance $stance, OfficialDecision $decision): string
    {
        $cast = match ($decision) {
            OfficialDecision::Yes => 'yes',
            OfficialDecision::No => 'no',
            OfficialDecision::Abstain => 'abstain',
            OfficialDecision::Absent, OfficialDecision::Excused, OfficialDecision::Present => 'absent',
            OfficialDecision::President, OfficialDecision::Resigned => null,
        };

        $expected = match ($stance) {
            Stance::Yes, Stance::LeanYes => 'yes',
            Stance::No, Stance::LeanNo => 'no',
            Stance::Abstain => 'abstain',
            Stance::Absent => 'absent',
            Stance::Unknown => null,
        };

        return match (true) {
            $cast === null => self::NOT_RATED,
            $expected === null => self::OPEN,
            $expected === $cast => self::HIT,
            in_array($expected, ['yes', 'no'], true) && in_array($cast, ['yes', 'no'], true) => self::SURPRISE,
            default => self::DEVIATION,
        };
    }

    /**
     * @param  iterable<string>  $matches
     * @return array{hits: int, surprises: int, deviations: int, open: int, notRated: int, rated: int, accuracy: int|null}
     *                                                                                                                     accuracy in percent, null if nothing could be rated
     */
    public static function summary(iterable $matches): array
    {
        $count = [self::HIT => 0, self::SURPRISE => 0, self::DEVIATION => 0, self::OPEN => 0, self::NOT_RATED => 0];

        foreach ($matches as $match) {
            $count[$match]++;
        }

        $rated = $count[self::HIT] + $count[self::SURPRISE] + $count[self::DEVIATION];

        return [
            'hits' => $count[self::HIT],
            'surprises' => $count[self::SURPRISE],
            'deviations' => $count[self::DEVIATION],
            'open' => $count[self::OPEN],
            'notRated' => $count[self::NOT_RATED],
            'rated' => $rated,
            'accuracy' => $rated === 0 ? null : (int) round($count[self::HIT] / $rated * 100),
        ];
    }
}

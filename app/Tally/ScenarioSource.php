<?php

namespace App\Tally;

use App\Enums\AssessmentSource;
use App\Enums\OfficialDecision;
use App\Enums\Stance;
use App\Models\Parliament\OfficialVoting;
use App\Models\Scenario;
use App\Models\Vote;
use Illuminate\Support\Collection;

/**
 * Where a new scenario takes its stances from, if not from a scenario of its
 * own vote: a scenario of another vote, or how members really voted (D-079).
 */
final readonly class ScenarioSource
{
    private function __construct(
        private ?Scenario $scenario,
        private ?Vote $result,
        private bool $swap,
    ) {}

    public static function scenario(Scenario $scenario, bool $swap = false): self
    {
        return new self($scenario, null, $swap);
    }

    /**
     * @param  Vote  $vote  a vote with its official result
     */
    public static function result(Vote $vote, bool $swap = false): self
    {
        return new self(null, $vote, $swap);
    }

    /**
     * @return Collection<int, Stance> person => stance, without open ones
     */
    public function stances(): Collection
    {
        /** @var Collection<int, Stance> $stances */
        $stances = $this->scenario !== null
            ? $this->scenario->assessments()->get(['person_id', 'stance'])->mapWithKeys(fn ($a) => [$a->person_id => self::fromExpectation($a->stance)])
            : OfficialVoting::query()->where('official_vote_id', $this->result?->official_vote_id)->get()
                ->mapWithKeys(fn (OfficialVoting $v) => [$v->person_id => self::fromDecision($v->decision)]);

        return $stances
            ->reject(fn (Stance $stance) => $stance === Stance::Unknown)
            ->map(fn (Stance $stance) => $this->swap ? self::opposite($stance) : $stance);
    }

    public function assessmentSource(): ?AssessmentSource
    {
        return $this->result !== null ? AssessmentSource::History : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function auditProperties(): array
    {
        return array_filter(['from_scenario' => $this->scenario?->id, 'from_result' => $this->result?->id, 'swapped' => $this->swap]);
    }

    /**
     * An absence expected elsewhere says nothing about this vote.
     */
    public static function fromExpectation(Stance $stance): Stance
    {
        return $stance === Stance::Absent ? Stance::Unknown : $stance;
    }

    /**
     * A past vote is a clue, not a commitment: Ja becomes «eher Ja».
     */
    public static function fromDecision(OfficialDecision $decision): Stance
    {
        return match ($decision) {
            OfficialDecision::Yes => Stance::LeanYes,
            OfficialDecision::No => Stance::LeanNo,
            OfficialDecision::Abstain => Stance::Abstain,
            default => Stance::Unknown,
        };
    }

    public static function opposite(Stance $stance): Stance
    {
        return match ($stance) {
            Stance::Yes => Stance::No,
            Stance::LeanYes => Stance::LeanNo,
            Stance::LeanNo => Stance::LeanYes,
            Stance::No => Stance::Yes,
            default => $stance,
        };
    }
}

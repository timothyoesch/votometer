<?php

namespace Database\Factories;

use App\Enums\Council;
use App\Enums\MajorityRule;
use App\Enums\OurPosition;
use App\Enums\VoteKind;
use App\Models\Affair;
use App\Models\Vote;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vote>
 */
class VoteFactory extends Factory
{
    protected $model = Vote::class;

    public function definition(): array
    {
        return [
            'council' => Council::NR,
            'title' => 'Gesamtabstimmung',
            'kind' => VoteKind::Gesamt,
            'planned_date' => null,
            'roster_date' => '2026-12-12',
            'our_position' => OurPosition::Yes,
            'majority_rule' => MajorityRule::Simple,
        ];
    }

    public function for_(Affair $affair): static
    {
        return $this->state(['affair_id' => $affair->id, 'workspace_id' => $affair->workspace_id]);
    }
}

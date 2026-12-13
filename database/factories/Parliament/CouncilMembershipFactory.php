<?php

namespace Database\Factories\Parliament;

use App\Enums\Council;
use App\Models\Parliament\CouncilMembership;
use App\Models\Parliament\Person;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CouncilMembership>
 */
class CouncilMembershipFactory extends Factory
{
    protected $model = CouncilMembership::class;

    public function definition(): array
    {
        return [
            'parl_id' => (string) Str::uuid(),
            'person_id' => Person::factory(),
            'council' => Council::NR,
            'start_date' => '2023-12-04',
            'end_date' => null,
        ];
    }
}

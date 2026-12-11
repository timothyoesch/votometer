<?php

namespace Database\Factories;

use App\Enums\OrganisationKind;
use App\Models\Organisation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Organisation>
 */
class OrganisationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'kind' => fake()->randomElement(OrganisationKind::cases()),
        ];
    }
}

<?php

namespace Database\Factories\Parliament;

use App\Models\Parliament\Person;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Person>
 */
class PersonFactory extends Factory
{
    protected $model = Person::class;

    public function definition(): array
    {
        return [
            'person_number' => fake()->unique()->numberBetween(20000, 99999),
            'person_id_code' => fake()->unique()->numberBetween(20000, 99999),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'gender' => fake()->randomElement(['f', 'm']),
        ];
    }
}

<?php

namespace Database\Factories;

use App\Models\Affair;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Affair>
 */
class AffairFactory extends Factory
{
    protected $model = Affair::class;

    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'title' => 'Geschäft '.implode(' ', (array) fake()->unique()->words(3)),
        ];
    }

    public function configure(): static
    {
        // workspace_id is not mass assignable on the model.
        return $this->afterMaking(function (Affair $affair) {
            $affair->workspace_id ??= Workspace::factory()->create()->id;
        });
    }
}

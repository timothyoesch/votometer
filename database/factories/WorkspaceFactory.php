<?php

namespace Database\Factories;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Workspace>
 */
class WorkspaceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Allianz '.fake()->unique()->word(),
        ];
    }

    public function withMember(User $user, WorkspaceRole $role = WorkspaceRole::Editor): static
    {
        return $this->afterCreating(fn (Workspace $workspace) => $workspace->addMember($user, $role));
    }

    public function ownedBy(User $user): static
    {
        return $this->state(['created_by' => $user->getKey()])->withMember($user, WorkspaceRole::Owner);
    }
}

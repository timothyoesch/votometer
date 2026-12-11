<?php

namespace Database\Factories;

use App\Enums\WorkspaceRole;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkspaceInvitation>
 */
class WorkspaceInvitationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'email' => fake()->unique()->safeEmail(),
            'role' => WorkspaceRole::Editor,
            'token_hash' => WorkspaceInvitation::hashToken(WorkspaceInvitation::newToken()),
            'expires_at' => now()->addDays(WorkspaceInvitation::VALID_DAYS),
        ];
    }

    /**
     * Use a known plain-text token (tests need it to build the link).
     */
    public function withToken(string $token): static
    {
        return $this->state(['token_hash' => WorkspaceInvitation::hashToken($token)]);
    }

    public function expired(): static
    {
        return $this->state(['expires_at' => now()->subMinute()]);
    }

    public function revoked(): static
    {
        return $this->state(['revoked_at' => now()]);
    }

    public function accepted(): static
    {
        return $this->state(['accepted_at' => now()]);
    }
}

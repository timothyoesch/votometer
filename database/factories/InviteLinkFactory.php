<?php

namespace Database\Factories;

use App\Enums\WorkspaceRole;
use App\Models\Affair;
use App\Models\InviteLink;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InviteLink>
 */
class InviteLinkFactory extends Factory
{
    public function definition(): array
    {
        return [
            'label' => 'Partner*innen',
            'role' => WorkspaceRole::Editor,
            'token_hash' => InviteLink::hashToken(InviteLink::newToken()),
        ];
    }

    public function forAffair(Affair $affair): static
    {
        return $this->state(['affair_id' => $affair->id, 'workspace_id' => $affair->workspace_id]);
    }

    /**
     * Use a known plain-text token (tests need it to build the link).
     */
    public function withToken(string $token): static
    {
        return $this->state(['token_hash' => InviteLink::hashToken($token)]);
    }
}

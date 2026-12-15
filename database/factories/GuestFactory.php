<?php

namespace Database\Factories;

use App\Models\Guest;
use App\Models\InviteLink;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Guest>
 */
class GuestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'display_name' => 'Gina Gast',
            'session_token_hash' => InviteLink::hashToken(InviteLink::newToken()),
            'last_seen_at' => now(),
        ];
    }

    public function through(InviteLink $link): static
    {
        return $this->state(['invite_link_id' => $link->id, 'affair_id' => $link->affair_id, 'workspace_id' => $link->workspace_id]);
    }

    /**
     * Use a known browser token (the value of the guest cookie).
     */
    public function withSession(string $token): static
    {
        return $this->state(['session_token_hash' => InviteLink::hashToken($token)]);
    }
}

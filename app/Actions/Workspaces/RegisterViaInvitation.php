<?php

namespace App\Actions\Workspaces;

use App\Models\User;
use App\Models\WorkspaceInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates the account of someone invited by e-mail (there is no public
 * registration). The e-mail is verified, because the link was sent to it.
 */
class RegisterViaInvitation
{
    public function __construct(private readonly AcceptInvitation $accept) {}

    public function handle(WorkspaceInvitation $invitation, string $name, string $password): User
    {
        if (! $invitation->isPending()) {
            throw ValidationException::withMessages(['invitation' => __('workspaces.invitations.invalid')]);
        }

        return DB::transaction(function () use ($invitation, $name, $password): User {
            $user = new User([
                'name' => trim($name),
                'email' => $invitation->email,
                'password' => $password,
            ]);
            $user->email_verified_at = now();
            $user->save();

            $this->accept->handle($invitation, $user);

            return $user;
        });
    }
}

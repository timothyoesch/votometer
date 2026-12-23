<?php

namespace App\Actions\Workspaces;

use App\Models\User;
use App\Models\WorkspaceInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates the account of someone invited by e-mail (there is no public
 * registration). Through the e-mailed link the address is verified, because
 * the link was sent to it. Through a copied link it isn't (D-092): the person
 * gets an e-mail to confirm it.
 */
class RegisterViaInvitation
{
    public function __construct(private readonly AcceptInvitation $accept) {}

    public function handle(WorkspaceInvitation $invitation, string $name, string $password, bool $viaCopyLink = false): User
    {
        if (! $invitation->isPending()) {
            throw ValidationException::withMessages(['invitation' => __('workspaces.invitations.invalid')]);
        }

        $user = DB::transaction(function () use ($invitation, $name, $password, $viaCopyLink): User {
            $user = new User([
                'name' => trim($name),
                'email' => $invitation->email,
                'password' => $password,
            ]);
            $user->email_verified_at = $viaCopyLink ? null : now();
            // They chose their own password: the account is in use.
            $user->activated_at = now();
            $user->save();

            $this->accept->handle($invitation, $user, $viaCopyLink);

            return $user;
        });

        if ($viaCopyLink) {
            $user->sendEmailVerificationNotification();
        }

        return $user;
    }
}

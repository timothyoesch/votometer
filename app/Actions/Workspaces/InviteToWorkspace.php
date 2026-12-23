<?php

namespace App\Actions\Workspaces;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Notifications\WorkspaceInvitationNotification;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class InviteToWorkspace
{
    /**
     * Invites an e-mail address. Existing users join after accepting; new
     * people set their name and password on the invitation page.
     */
    public function handle(Workspace $workspace, User $inviter, string $email, WorkspaceRole $role): WorkspaceInvitation
    {
        $email = Str::lower(trim($email));

        $alreadyMember = $workspace->members()->whereRaw('lower(users.email) = ?', [$email])->exists();

        if ($alreadyMember) {
            throw ValidationException::withMessages(['email' => __('workspaces.invitations.already_member')]);
        }

        $token = WorkspaceInvitation::newToken();

        $invitation = DB::transaction(function () use ($workspace, $inviter, $email, $role, $token): WorkspaceInvitation {
            // A new invitation replaces any open one for the same address.
            $workspace->invitations()->pending()->where('email', $email)->update(['revoked_at' => now()]);

            return $workspace->invitations()->create([
                'email' => $email,
                'role' => $role,
                'token_hash' => WorkspaceInvitation::hashToken($token),
                'invited_by' => $inviter->id,
                'expires_at' => now()->addDays(WorkspaceInvitation::VALID_DAYS),
            ]);
        });

        // Queued. If even that fails, the invitation stays: its link can be copied (D-092).
        try {
            Notification::route('mail', $email)->notify(new WorkspaceInvitationNotification($invitation, $token));
        } catch (Throwable $e) {
            report($e);
        }

        Audit::log('workspace.invitation_created', $workspace, [
            'invitation_id' => $invitation->id,
            'email' => $email,
            'role' => $role->value,
        ], $inviter);

        return $invitation;
    }
}

<?php

namespace App\Http\Controllers;

use App\Actions\Workspaces\AcceptInvitation;
use App\Actions\Workspaces\RegisterViaInvitation;
use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Guests\GuestService;
use App\Guests\GuestSession;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The link in an invitation e-mail, or the copied link of the same invitation
 * (D-092). Works for signed-in users, existing users who still have to sign
 * in, and new people who create their account here.
 */
class InvitationController extends Controller
{
    use PasswordValidationRules, ProfileValidationRules;

    public function show(Request $request, string $token): Response
    {
        $invitation = WorkspaceInvitation::findByToken($token);

        if ($invitation === null || ! $invitation->isPending()) {
            return Inertia::render('invitations/Show', ['status' => 'invalid', 'token' => $token]);
        }

        $user = $request->user();
        $emailMatches = $user instanceof User && Str::lower($user->email) === $invitation->email;
        $viaCopyLink = $invitation->isCopyToken($token);

        $status = match (true) {
            // A copied link doesn't prove the address (AcceptInvitation).
            $user instanceof User && $emailMatches && $viaCopyLink && ! $user->hasVerifiedEmail() && $user->workspaces()->exists() => 'verify_first',
            $user !== null && $emailMatches => 'accept',
            $user !== null => 'wrong_account',
            User::query()->whereRaw('lower(email) = ?', [$invitation->email])->exists() => 'login',
            default => 'register',
        };

        if ($status === 'login') {
            // Come back here after signing in.
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return Inertia::render('invitations/Show', [
            'status' => $status,
            'token' => $token,
            'invitation' => [
                'workspace' => $invitation->workspace->name,
                'invitedBy' => $invitation->inviter?->name,
                'role' => $invitation->role->label(),
                'email' => $invitation->email,
            ],
            'viaCopyLink' => $viaCopyLink,
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function accept(Request $request, string $token, AcceptInvitation $accept): RedirectResponse
    {
        $invitation = WorkspaceInvitation::findByToken($token);
        abort_if($invitation === null, 404);

        /** @var User $user */
        $user = $request->user();
        $accept->handle($invitation, $user, $invitation->isCopyToken($token));

        // Was a guest in this browser before: now a member, so it's theirs.
        if (($session = GuestSession::token($request)) !== null) {
            app(GuestService::class)->claim($user, $session);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('workspaces.invitations.accepted')]);

        return to_route('workspaces.show', $invitation->workspace);
    }

    public function register(Request $request, string $token, RegisterViaInvitation $register): RedirectResponse
    {
        $invitation = WorkspaceInvitation::findByToken($token);
        abort_if($invitation === null, 404);

        $validated = $request->validate([
            'name' => $this->nameRules(),
            'password' => $this->passwordRules(),
        ]);

        abort_if(User::query()->whereRaw('lower(email) = ?', [$invitation->email])->exists(), 409);

        $user = $register->handle($invitation, $validated['name'], $validated['password'], $invitation->isCopyToken($token));

        Auth::login($user);
        $request->session()->regenerate();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('workspaces.invitations.accepted')]);

        return to_route('workspaces.show', $invitation->workspace);
    }
}

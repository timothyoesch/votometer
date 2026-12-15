<?php

namespace App\Http\Controllers\Guests;

use App\Guests\GuestService;
use App\Guests\GuestSession;
use App\Http\Controllers\Controller;
use App\Models\InviteLink;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * An invite link (PLAN.md §7.4): enter a name, land on the affair.
 */
class JoinController extends Controller
{
    public function show(Request $request, string $token): Response|RedirectResponse
    {
        $link = InviteLink::findByToken($token);

        if ($link === null || $link->isRevoked() || $link->affair === null) {
            return Inertia::render('guests/Join', ['status' => 'invalid', 'token' => $token]);
        }

        // Members don't need a guest identity.
        $user = $request->user();
        if ($user instanceof User && $user->isMemberOf($link->affair->workspace)) {
            return to_route('workspaces.affairs.show', [$link->affair->workspace, $link->affair]);
        }

        $guest = GuestSession::find($request, $link->affair_id);
        if ($guest !== null && $guest->invite_link_id === $link->id && $guest->isActive()) {
            return to_route('guest.affair', $link->affair);
        }

        if (! $link->acceptsGuests() || $guest?->banned_at !== null) {
            return Inertia::render('guests/Join', ['status' => 'invalid', 'token' => $token]);
        }

        return Inertia::render('guests/Join', [
            'status' => 'join',
            'token' => $token,
            'affair' => ['title' => $link->affair->title, 'shortNumber' => $link->affair->short_number],
            'invitedBy' => $link->creator?->name,
            'canEdit' => $link->role->canEditContent(),
            'name' => $guest?->display_name,
        ]);
    }

    public function store(Request $request, string $token, GuestService $guests): RedirectResponse
    {
        $name = trim($request->validate(['name' => ['required', 'string', 'min:2', 'max:80']])['name']);

        $link = InviteLink::findByToken($token);
        abort_if($link === null || $link->affair === null, 404);

        $session = GuestSession::token($request) ?? InviteLink::newToken();
        $guests->join($link, $name, $session);

        return to_route('guest.affair', $link->affair)->withCookie(GuestSession::cookie($request, $session));
    }
}

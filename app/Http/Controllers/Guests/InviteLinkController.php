<?php

namespace App\Http\Controllers\Guests;

use App\Enums\WorkspaceRole;
use App\Guests\GuestService;
use App\Http\Controllers\Controller;
use App\Models\Affair;
use App\Models\Guest;
use App\Models\InviteLink;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Editors manage the invite links and guests of an affair (PLAN.md §7.4).
 */
class InviteLinkController extends Controller
{
    public function __construct(private readonly GuestService $guests) {}

    public function store(Request $request, Workspace $workspace, Affair $affair): RedirectResponse
    {
        Gate::authorize('manageGuests', $affair);

        $validated = $request->validate([
            'label' => ['required', 'string', 'max:100'],
            'role' => ['required', Rule::in([WorkspaceRole::Editor->value, WorkspaceRole::Viewer->value])],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'expires_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);

        $result = $this->guests->createLink(
            $affair,
            $this->user($request),
            $validated['label'],
            WorkspaceRole::from($validated['role']),
            isset($validated['max_uses']) ? (int) $validated['max_uses'] : null,
            // Valid through the whole day.
            isset($validated['expires_on']) ? CarbonImmutable::parse($validated['expires_on'])->endOfDay() : null,
        );

        // The only time the link can be shown: the database has just the hash.
        Inertia::flash('inviteUrl', route('join.show', $result['token']));

        return back();
    }

    public function destroy(Request $request, Workspace $workspace, Affair $affair, InviteLink $inviteLink): RedirectResponse
    {
        Gate::authorize('manageGuests', $affair);

        $this->guests->revoke($inviteLink, $this->user($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('guests.revoked')]);

        return back();
    }

    public function ban(Request $request, Workspace $workspace, Affair $affair, Guest $guest): RedirectResponse
    {
        Gate::authorize('manageGuests', $affair);

        $this->guests->ban($guest, $this->user($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('guests.banned')]);

        return back();
    }

    public function unban(Request $request, Workspace $workspace, Affair $affair, Guest $guest): RedirectResponse
    {
        Gate::authorize('manageGuests', $affair);

        $this->guests->unban($guest, $this->user($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('guests.unbanned')]);

        return back();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}

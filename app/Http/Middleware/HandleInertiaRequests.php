<?php

namespace App\Http\Middleware;

use App\Enums\WorkspaceRole;
use App\Models\Guest;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            // Lazy: evaluated when the page renders, i.e. after ResolveWorkspace ran.
            'workspaces' => fn () => $this->workspaces($request),
            'currentWorkspace' => fn () => $this->currentWorkspace($request),
            // Set by ResolveGuest on the pages of an invite-link guest.
            'guest' => fn () => $this->guest($request),
            // The bell (D-107).
            'notifications' => fn () => $request->user() instanceof User ? ['unread' => $request->user()->unreadNotifications()->count()] : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * @return array{id: string, name: string, affairId: string, canEdit: bool}|null
     */
    private function guest(Request $request): ?array
    {
        $guest = $request->attributes->get('guest');

        return $guest instanceof Guest ? [
            'id' => $guest->id,
            'name' => $guest->display_name,
            'affairId' => $guest->affair_id,
            'canEdit' => $guest->inviteLink->role->canEditContent(),
        ] : null;
    }

    /**
     * Workspaces for the switcher.
     *
     * @return array<int, array{id: string, name: string, slug: string, role: string}>
     */
    private function workspaces(Request $request): array
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return [];
        }

        return $user->workspaces()->active()
            ->orderBy('name')
            ->get(['workspaces.id', 'workspaces.name', 'workspaces.slug'])
            ->map(fn (Workspace $workspace) => [
                'id' => $workspace->id,
                'name' => $workspace->name,
                'slug' => $workspace->slug,
                'role' => $workspace->membership->role->value,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{id: string, name: string, slug: string, role: string, committeeWork: bool, can: array<string, bool>}|null
     */
    private function currentWorkspace(Request $request): ?array
    {
        $workspace = app(CurrentWorkspace::class)->get();
        $user = $request->user();

        if ($workspace === null || ! $user instanceof User) {
            return null;
        }

        return [
            'id' => $workspace->id,
            'name' => $workspace->name,
            'slug' => $workspace->slug,
            'role' => ($user->roleIn($workspace) ?? WorkspaceRole::Viewer)->value,
            'committeeWork' => $workspace->committee_work,
            'can' => [
                'update' => $user->can('update', $workspace),
                'inviteMembers' => $user->can('inviteMembers', $workspace),
                'manageMembers' => $user->can('manageMembers', $workspace),
            ],
        ];
    }
}

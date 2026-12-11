<?php

namespace App\Http\Controllers\Workspaces;

use App\Actions\Workspaces\CreateWorkspace;
use App\Enums\WorkspaceRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $workspaces = $user->workspaces()
            ->withCount('members')
            ->orderBy('name')
            ->get()
            ->map(fn (Workspace $workspace) => [
                'id' => $workspace->id,
                'name' => $workspace->name,
                'slug' => $workspace->slug,
                'role' => $workspace->membership->role->value,
                'roleLabel' => $workspace->membership->role->label(),
                'membersCount' => $workspace->members_count,
            ]);

        return Inertia::render('workspaces/Index', [
            'workspaces' => $workspaces,
            'canCreate' => $user->can('create', Workspace::class),
        ]);
    }

    public function store(Request $request, CreateWorkspace $create): RedirectResponse
    {
        Gate::authorize('create', Workspace::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $workspace = $create->handle($user, $validated['name']);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('workspaces.created')]);

        return to_route('workspaces.show', $workspace);
    }

    public function show(Request $request, Workspace $workspace): Response
    {
        Gate::authorize('view', $workspace);

        /** @var User $user */
        $user = $request->user();
        $role = $user->roleIn($workspace) ?? WorkspaceRole::Viewer;

        return Inertia::render('workspaces/Show', [
            'workspace' => [
                'name' => $workspace->name,
                'slug' => $workspace->slug,
                'membersCount' => $workspace->members()->count(),
                'roleLabel' => $role->label(),
            ],
        ]);
    }

    public function edit(Workspace $workspace): Response
    {
        Gate::authorize('update', $workspace);

        return Inertia::render('workspaces/Settings', [
            'workspace' => [
                'name' => $workspace->name,
                'slug' => $workspace->slug,
            ],
        ]);
    }

    public function update(Request $request, Workspace $workspace): RedirectResponse
    {
        Gate::authorize('update', $workspace);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
        ]);

        $old = $workspace->name;
        $workspace->update(['name' => trim($validated['name'])]);

        if ($old !== $workspace->name) {
            Audit::log('workspace.renamed', $workspace, ['old' => $old, 'new' => $workspace->name]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('workspaces.saved')]);

        return to_route('workspaces.edit', $workspace);
    }
}

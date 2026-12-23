<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * /dashboard (Fortify's home): go to the last used workspace, else the first
 * one, else the workspace list.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $workspace = $user->current_workspace_id
            ? $user->workspaces()->active()->whereKey($user->current_workspace_id)->first()
            : null;

        $workspace ??= $user->workspaces()->active()->orderBy('name')->first();

        return $workspace
            ? to_route('workspaces.show', $workspace)
            : to_route('workspaces.index');
    }
}

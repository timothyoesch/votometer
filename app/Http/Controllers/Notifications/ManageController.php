<?php

namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\Support\Preferences;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The preferences behind the signed link in every e-mail (D-107): no login
 * needed, nothing else reachable.
 */
class ManageController extends Controller
{
    public function show(User $user): Response
    {
        return Inertia::render('notifications/Manage', [
            'name' => $user->name,
            'workspaces' => Preferences::forUser($user),
            'updateUrl' => URL::signedRoute('notifications.manage.update', ['user' => $user->id]),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        Preferences::save($request, $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('notifications.saved')]);

        return back();
    }
}

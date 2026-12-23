<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\Support\Preferences;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings → Benachrichtigungen: per workspace (D-107).
 */
class NotificationController extends Controller
{
    public function edit(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('settings/Notifications', ['workspaces' => Preferences::forUser($user)]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        Preferences::save($request, $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('notifications.saved')]);

        return back();
    }
}

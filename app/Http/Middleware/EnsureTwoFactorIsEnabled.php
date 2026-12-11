<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Workspace owners and super admins must confirm 2FA before they can continue.
 * They are sent to the security settings until they have done so.
 */
class EnsureTwoFactorIsEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! config('votometer.require_two_factor')
            || ! $user instanceof User
            || $user->hasConfirmedTwoFactor()
            || ! $user->requiresTwoFactor()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, __('security.two_factor_required'));
        }

        Inertia::flash('toast', ['type' => 'warning', 'message' => __('security.two_factor_required')]);

        return redirect()->route('security.edit');
    }
}

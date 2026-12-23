<?php

namespace App\Http\Middleware;

use App\Agreements\Acceptances;
use App\Agreements\Agreement;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every user accepts the current Nutzungsbedingungen before using the app:
 * at first sign-in and after each new version (D-102). The settings stay
 * open, so someone who declines can still delete their account.
 */
class EnsureTermsAccepted
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || Acceptances::hasAccepted($user, Agreement::Terms)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, __('agreements.terms.required'));
        }

        if ($request->isMethod('GET')) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return redirect()->route('terms.show');
    }
}

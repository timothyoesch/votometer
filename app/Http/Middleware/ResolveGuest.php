<?php

namespace App\Http\Middleware;

use App\Guests\GuestSession;
use App\Models\Affair;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Auth\RequestGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * For routes under /guest/{affair}: only guests of that affair get in, and
 * only while they are neither banned nor their link revoked. Checked on every
 * request. Everyone else gets a 404, as in ResolveWorkspace.
 */
class ResolveGuest
{
    public function __construct(private readonly CurrentWorkspace $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $affair = $request->route('affair');
        abort_unless($affair instanceof Affair, 404);
        // Locked for deletion (D-111).
        abort_if($affair->workspace->isLocked(), 404);

        $guest = GuestSession::find($request, $affair->id);

        if ($guest === null) {
            // E.g. after claiming: members use the normal page.
            $user = Auth::guard('web')->user();
            if ($request->isMethod('GET') && ! $request->expectsJson() && $user instanceof User && $user->isMemberOf($affair->workspace)) {
                return to_route('workspaces.affairs.show', [$affair->workspace, $affair]);
            }

            abort(404);
        }

        if (! $guest->isActive()) {
            abort_if($request->expectsJson() || ! $request->isMethod('GET'), 404);

            return Inertia::render('guests/Ended')->toResponse($request)->setStatusCode(404);
        }

        /** @var RequestGuard $guard */
        $guard = Auth::guard('guest');
        $guard->setUser($guest);
        Auth::shouldUse('guest');
        $this->current->set($affair->workspace);
        $request->attributes->set('guest', $guest);

        if ($guest->last_seen_at === null || $guest->last_seen_at->diffInSeconds(now()) >= 60) {
            $guest->forceFill(['last_seen_at' => now()])->saveQuietly();
        }

        return $next($request);
    }
}

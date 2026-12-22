<?php

namespace App\Http\Middleware;

use App\Committees\CommitteeVisibility;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Turns on the Kommission content scope for the request (D-103), and off
 * again afterwards, so tests and long-running processes start clean.
 * Pages of an invite-link guest never show Kommission content, even to
 * someone who is also signed in.
 */
class RestrictCommitteeContent
{
    public function __construct(private readonly CommitteeVisibility $visibility) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->visibility->restrictTo(function () use ($request) {
            if ($request->attributes->has('guest') || $request->route()?->named('guest.*')) {
                return null;
            }

            return $request->user();
        });

        try {
            return $next($request);
        } finally {
            $this->visibility->lift();
        }
    }
}

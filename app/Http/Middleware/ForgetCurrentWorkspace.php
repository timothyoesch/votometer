<?php

namespace App\Http\Middleware;

use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every request starts without a current workspace. Route bindings run
 * before ResolveWorkspace; in long-running processes (tests, Octane) they
 * would otherwise be scoped to the previous request's workspace.
 */
class ForgetCurrentWorkspace
{
    public function __construct(private readonly CurrentWorkspace $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->current->forget();

        return $next($request);
    }
}

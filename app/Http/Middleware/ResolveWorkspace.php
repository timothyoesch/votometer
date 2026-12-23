<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For routes under /w/{workspace}: only members get in. Everyone else gets a
 * 404 (not 403), so the existence of a workspace is not revealed.
 */
class ResolveWorkspace
{
    public function __construct(private readonly CurrentWorkspace $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $workspace = $request->route('workspace');
        $user = $request->user();

        abort_unless($workspace instanceof Workspace && $user instanceof User, 404);
        abort_unless($user->isMemberOf($workspace), 404);
        // Locked for deletion (D-111): as if it were gone.
        abort_if($workspace->isLocked(), 404);

        $this->current->set($workspace);

        if ($user->current_workspace_id !== $workspace->id) {
            $user->forceFill(['current_workspace_id' => $workspace->id])->saveQuietly();
        }

        return $next($request);
    }
}

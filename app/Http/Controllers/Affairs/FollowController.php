<?php

namespace App\Http\Controllers\Affairs;

use App\Http\Controllers\Controller;
use App\Models\Affair;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Follow a Geschäft: its new comments go into the daily digest (D-107).
 */
class FollowController extends Controller
{
    public function store(Request $request, Workspace $workspace, Affair $affair): RedirectResponse
    {
        Gate::authorize('view', $affair);

        DB::table('affair_followers')->insertOrIgnore([
            'affair_id' => $affair->id, 'user_id' => $this->user($request)->id, 'workspace_id' => $workspace->id, 'created_at' => now(),
        ]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('notifications.following')]);

        return back();
    }

    public function destroy(Request $request, Workspace $workspace, Affair $affair): RedirectResponse
    {
        Gate::authorize('view', $affair);

        DB::table('affair_followers')->where('affair_id', $affair->id)->where('user_id', $this->user($request)->id)->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('notifications.unfollowed')]);

        return back();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}

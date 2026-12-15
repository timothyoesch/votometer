<?php

namespace App\Http\Controllers\Tally;

use App\Http\Controllers\Controller;
use App\Models\Affair;
use App\Models\Result;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Tally\OfficialResultService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * The official result a vote is compared with: link and remove. Results are
 * added in ResultController.
 */
class OfficialResultController extends Controller
{
    public function update(Request $request, Workspace $workspace, Affair $affair, Vote $vote, OfficialResultService $results): RedirectResponse
    {
        Gate::authorize('linkResult', $vote);

        $id = $request->validate([
            'result_id' => ['required', 'uuid', Rule::exists(Result::class, 'id')->where('affair_id', $affair->id)->whereNull('deleted_at')],
        ])['result_id'];

        $results->link($vote, $affair->results()->whereKey($id)->firstOrFail(), $this->user($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('results.linked')]);

        return back();
    }

    public function destroy(Request $request, Workspace $workspace, Affair $affair, Vote $vote, OfficialResultService $results): RedirectResponse
    {
        Gate::authorize('linkResult', $vote);

        $results->unlink($vote, $this->user($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('results.unlinked')]);

        return back();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}

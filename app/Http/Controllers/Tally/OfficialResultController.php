<?php

namespace App\Http\Controllers\Tally;

use App\Http\Controllers\Concerns\AllowsSlowSource;
use App\Http\Controllers\Controller;
use App\Models\Affair;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Parliament\Import\OfficialVoteCandidate;
use App\Parliament\Import\OfficialVoteFinder;
use App\Parliament\Import\OfficialVoteImportException;
use App\Tally\OfficialResultService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use RuntimeException;

/**
 * The official result of a vote: find, link, remove.
 */
class OfficialResultController extends Controller
{
    use AllowsSlowSource;

    public function index(Workspace $workspace, Affair $affair, Vote $vote, OfficialVoteFinder $finder): JsonResponse
    {
        Gate::authorize('linkResult', $vote);
        $this->allowSlowSource();

        try {
            $candidates = $finder->forVote($vote);
        } catch (RuntimeException $e) {
            report($e);

            return response()->json(['message' => __('results.errors.unavailable')], 503);
        }

        return response()->json(['candidates' => array_map(fn (OfficialVoteCandidate $c) => $c->toArray(), $candidates)]);
    }

    public function update(Request $request, Workspace $workspace, Affair $affair, Vote $vote, OfficialResultService $results): RedirectResponse
    {
        Gate::authorize('linkResult', $vote);

        $sourceId = $request->validate(['source_id' => ['required', 'string', 'max:64']])['source_id'];
        $this->allowSlowSource();

        try {
            $results->link($vote, $sourceId, $this->user($request));
        } catch (OfficialVoteImportException $e) {
            throw ValidationException::withMessages(['source_id' => $e->getMessage()]);
        } catch (RuntimeException $e) {
            report($e);

            throw ValidationException::withMessages(['source_id' => __('results.errors.unavailable')]);
        }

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

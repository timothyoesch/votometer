<?php

namespace App\Http\Controllers\Tally;

use App\Http\Controllers\Concerns\AddsOfficialResults;
use App\Http\Controllers\Concerns\AllowsSlowSource;
use App\Http\Controllers\Controller;
use App\Models\Affair;
use App\Models\Result;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Parliament\Import\OfficialVoteCandidate;
use App\Parliament\Import\OfficialVoteFinder;
use App\Tally\OfficialResultService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use RuntimeException;

/**
 * The official result a vote is compared with: find, link, remove.
 */
class OfficialResultController extends Controller
{
    use AddsOfficialResults, AllowsSlowSource;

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

        $validated = $request->validate([
            'result_id' => ['required_without:source_id', 'uuid', Rule::exists(Result::class, 'id')->where('affair_id', $affair->id)->whereNull('deleted_at')],
            // The dialog on the vote page adds and links in one step.
            'source_id' => ['required_without:result_id', 'string', 'max:64'],
        ]);
        $user = $this->user($request);

        if (isset($validated['result_id'])) {
            $result = $affair->results()->whereKey($validated['result_id'])->firstOrFail();
        } else {
            $this->allowSlowSource();
            $result = $this->fromSource(fn () => $results->add($affair, $vote->council, $validated['source_id'], $user, rule: $vote->majority_rule));
        }

        $results->link($vote, $result, $user);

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

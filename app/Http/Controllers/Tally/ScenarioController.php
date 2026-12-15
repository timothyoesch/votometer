<?php

namespace App\Http\Controllers\Tally;

use App\Http\Controllers\Concerns\ManagesScenarios;
use App\Http\Controllers\Concerns\ShowsMemberHistory;
use App\Http\Controllers\Controller;
use App\Models\Affair;
use App\Models\Scenario;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Tally\ScenarioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Scenario management on the vote page (PLAN.md §6.4).
 */
class ScenarioController extends Controller
{
    use ManagesScenarios, ShowsMemberHistory;

    public function __construct(private readonly ScenarioService $scenarios) {}

    public function create(Request $request, Workspace $workspace, Affair $affair, Vote $vote): Response
    {
        return $this->createScenarioPage($request, $affair, $vote, $this->user($request));
    }

    public function store(Request $request, Workspace $workspace, Affair $affair, Vote $vote): RedirectResponse
    {
        $scenario = $this->createScenario($request, $vote, $this->user($request));

        return to_route('workspaces.affairs.votes.scenarios.show', [$workspace, $affair, $vote, $scenario]);
    }

    public function update(Request $request, Workspace $workspace, Affair $affair, Vote $vote, Scenario $scenario): RedirectResponse
    {
        $this->renameScenario($request, $scenario, $this->user($request));

        return back();
    }

    public function setMain(Request $request, Workspace $workspace, Affair $affair, Vote $vote, Scenario $scenario): RedirectResponse
    {
        Gate::authorize('setMain', $scenario);

        $this->scenarios->setMain($scenario, $this->user($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('scenarios.main_set')]);

        return back();
    }

    public function lock(Request $request, Workspace $workspace, Affair $affair, Vote $vote, Scenario $scenario): RedirectResponse
    {
        Gate::authorize('lock', $scenario);

        $this->scenarios->lock($scenario, $this->user($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('scenarios.locked')]);

        return back();
    }

    public function unlock(Request $request, Workspace $workspace, Affair $affair, Vote $vote, Scenario $scenario): RedirectResponse
    {
        Gate::authorize('unlock', $scenario);

        $this->scenarios->unlock($scenario, $this->user($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('scenarios.unlocked')]);

        return back();
    }

    public function verify(Request $request, Workspace $workspace, Affair $affair, Vote $vote, Scenario $scenario): RedirectResponse
    {
        Gate::authorize('verify', $scenario);

        $comment = $request->validate(['comment' => ['nullable', 'string', 'max:1000']])['comment'] ?? null;
        $this->scenarios->verify($scenario, $comment, $this->user($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('scenarios.verified')]);

        return back();
    }

    public function destroy(Request $request, Workspace $workspace, Affair $affair, Vote $vote, Scenario $scenario): RedirectResponse
    {
        $this->deleteScenario($scenario, $this->user($request));

        return to_route('workspaces.affairs.votes.show', [$workspace, $affair, $vote]);
    }

    public function compare(Request $request, Workspace $workspace, Affair $affair, Vote $vote, Scenario $scenario): JsonResponse
    {
        return $this->compareScenario($request, $vote, $scenario);
    }

    public function history(Request $request, Workspace $workspace, Affair $affair, Vote $vote, Scenario $scenario): JsonResponse
    {
        return $this->memberHistory($request, $scenario);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}

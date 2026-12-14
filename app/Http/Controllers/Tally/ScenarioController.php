<?php

namespace App\Http\Controllers\Tally;

use App\Enums\Stance;
use App\Http\Controllers\Controller;
use App\Models\Affair;
use App\Models\AssessmentEvent;
use App\Models\Parliament\ParlGroup;
use App\Models\Scenario;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Tally\ScenarioService;
use App\Tally\TallyCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Scenario management on the vote page (PLAN.md §6.4).
 */
class ScenarioController extends Controller
{
    public function __construct(private readonly ScenarioService $scenarios) {}

    public function store(Request $request, Workspace $workspace, Affair $affair, Vote $vote): RedirectResponse
    {
        Gate::authorize('create', [Scenario::class, $vote]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'branch_from' => ['nullable', 'uuid', Rule::exists(Scenario::class, 'id')->where('vote_id', $vote->id)->whereNull('deleted_at')],
            'group_lines' => ['array'],
            'group_lines.*' => ['nullable', Rule::enum(Stance::class)],
        ]);

        $groupLines = array_filter($validated['group_lines'] ?? [], fn ($stance) => $stance !== null && $stance !== '');
        $validGroups = ParlGroup::query()->whereIn('id', array_keys($groupLines))->pluck('id')->all();

        /** @var User $user */
        $user = $request->user();
        $scenario = $this->scenarios->create(
            $vote,
            $validated['name'],
            $user,
            isset($validated['branch_from']) ? Scenario::query()->whereKey($validated['branch_from'])->firstOrFail() : null,
            array_intersect_key($groupLines, array_flip($validGroups)),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('scenarios.created')]);

        return to_route('workspaces.affairs.votes.scenarios.show', [$workspace, $affair, $vote, $scenario]);
    }

    public function update(Request $request, Workspace $workspace, Affair $affair, Vote $vote, Scenario $scenario): RedirectResponse
    {
        Gate::authorize('update', $scenario);

        $name = $request->validate(['name' => ['required', 'string', 'max:100']])['name'];
        $this->scenarios->rename($scenario, $name, $this->user($request));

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
        Gate::authorize('delete', $scenario);

        $this->scenarios->delete($scenario, $this->user($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('scenarios.deleted')]);

        return to_route('workspaces.affairs.votes.show', [$workspace, $affair, $vote]);
    }

    /**
     * Members whose stance differs from another scenario of the same vote,
     * and that scenario's count.
     */
    public function compare(Request $request, Workspace $workspace, Affair $affair, Vote $vote, Scenario $scenario, TallyCalculator $calculator): JsonResponse
    {
        Gate::authorize('view', $scenario);

        $otherId = $request->validate(['with' => ['required', 'uuid']])['with'];
        $other = $vote->scenarios()->whereKey($otherId)->firstOrFail();

        $counts = $other->assessments()->where('off_roster', false)->get()
            ->countBy(fn ($a) => $a->stance->value)->all();

        return response()->json([
            'scenario' => ['id' => $other->id, 'name' => $other->name],
            'diff' => $this->scenarios->compare($scenario, $other),
            'counts' => $counts,
        ]);
    }

    /**
     * History of one member in this scenario (PLAN.md §6.4).
     */
    public function history(Request $request, Workspace $workspace, Affair $affair, Vote $vote, Scenario $scenario): JsonResponse
    {
        Gate::authorize('view', $scenario);

        $personId = (int) $request->validate(['person' => ['required', 'integer']])['person'];

        $events = AssessmentEvent::query()
            ->where('scenario_id', $scenario->id)
            ->where('person_id', $personId)
            ->with('actor')
            ->latest('created_at')
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(fn (AssessmentEvent $e) => [
                'id' => $e->id,
                'at' => $e->created_at->toIso8601String(),
                'by' => $e->actor?->actorName(),
                'old' => $e->old_stance,
                'new' => $e->new_stance,
                'confidence' => $e->new_confidence,
                'source' => $e->new_source,
                'note' => $e->new_note !== $e->old_note ? $e->new_note : null,
                'undo' => $e->undo_of_batch_id !== null,
            ]);

        return response()->json(['events' => $events]);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}

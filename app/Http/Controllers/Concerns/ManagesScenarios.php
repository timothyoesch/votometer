<?php

namespace App\Http\Controllers\Concerns;

use App\Contracts\Actor;
use App\Enums\Stance;
use App\Models\Parliament\ParlGroup;
use App\Models\Scenario;
use App\Models\Vote;
use App\Tally\ScenarioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * What members and guests can both do with scenarios: create, rename, delete
 * and compare. ScenarioPolicy decides who may.
 */
trait ManagesScenarios
{
    protected function createScenario(Request $request, Vote $vote, Actor $actor): Scenario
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

        $scenario = app(ScenarioService::class)->create(
            $vote,
            $validated['name'],
            $actor,
            isset($validated['branch_from']) ? Scenario::query()->whereKey($validated['branch_from'])->firstOrFail() : null,
            array_intersect_key($groupLines, array_flip($validGroups)),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('scenarios.created')]);

        return $scenario;
    }

    protected function renameScenario(Request $request, Scenario $scenario, Actor $actor): void
    {
        Gate::authorize('update', $scenario);

        $name = $request->validate(['name' => ['required', 'string', 'max:100']])['name'];
        app(ScenarioService::class)->rename($scenario, $name, $actor);
    }

    protected function deleteScenario(Scenario $scenario, Actor $actor): void
    {
        Gate::authorize('delete', $scenario);

        app(ScenarioService::class)->delete($scenario, $actor);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('scenarios.deleted')]);
    }

    /**
     * Members whose stance differs from another scenario of the same vote,
     * and that scenario's count.
     */
    protected function compareScenario(Request $request, Vote $vote, Scenario $scenario): JsonResponse
    {
        Gate::authorize('view', $scenario);

        $otherId = $request->validate(['with' => ['required', 'uuid']])['with'];
        $other = $vote->scenarios()->whereKey($otherId)->firstOrFail();

        $counts = $other->assessments()->where('off_roster', false)->get()
            ->countBy(fn ($a) => $a->stance->value)->all();

        return response()->json([
            'scenario' => ['id' => $other->id, 'name' => $other->name],
            'diff' => app(ScenarioService::class)->compare($scenario, $other),
            'counts' => $counts,
        ]);
    }
}

<?php

namespace App\Http\Controllers\Concerns;

use App\Contracts\Actor;
use App\Enums\Stance;
use App\Http\Presenters\CreateScenarioPage;
use App\Models\Affair;
use App\Models\Parliament\ParlGroup;
use App\Models\Scenario;
use App\Models\Vote;
use App\Tally\ScenarioService;
use App\Tally\ScenarioSource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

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
            'from_scenario' => ['nullable', 'uuid', 'prohibits:branch_from,from_result'],
            'from_result' => ['nullable', 'uuid', 'prohibits:branch_from,from_scenario'],
            'swap' => ['boolean'],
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
            $this->scenarioSource($validated, $vote),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('scenarios.created')]);

        return $scenario;
    }

    /**
     * A scenario or official result of another vote in the same council that
     * the actor may see; guests only see votes of their affair.
     *
     * @param  array<string, mixed>  $validated
     */
    private function scenarioSource(array $validated, Vote $vote): ?ScenarioSource
    {
        $swap = (bool) ($validated['swap'] ?? false);

        if (isset($validated['from_scenario'])) {
            $scenario = Scenario::query()->whereKey($validated['from_scenario'])->whereHas('vote.affair')->first();

            if ($scenario === null || $scenario->vote->council !== $vote->council || Gate::denies('view', $scenario)) {
                throw ValidationException::withMessages(['from_scenario' => __('scenarios.source_unavailable')]);
            }

            return ScenarioSource::scenario($scenario, $swap);
        }

        if (isset($validated['from_result'])) {
            $other = Vote::query()->whereKey($validated['from_result'])->whereHas('affair')->whereNotNull('official_vote_id')->first();

            if ($other === null || $other->council !== $vote->council || Gate::denies('view', $other)) {
                throw ValidationException::withMessages(['from_result' => __('scenarios.source_unavailable')]);
            }

            return ScenarioSource::result($other, $swap);
        }

        return null;
    }

    protected function createScenarioPage(Request $request, Affair $affair, Vote $vote, Actor $actor): Response
    {
        Gate::authorize('create', [Scenario::class, $vote]);

        $from = $request->query('from');

        return Inertia::render('votes/CreateScenario', app(CreateScenarioPage::class)->props($affair, $vote, $actor, is_string($from) ? $from : null));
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

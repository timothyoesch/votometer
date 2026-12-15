<?php

namespace App\Http\Controllers\Concerns;

use App\Contracts\Actor;
use App\Enums\Stance;
use App\Http\Presenters\CreateScenarioPage;
use App\Http\Presenters\ScenarioListPage;
use App\Models\Affair;
use App\Models\Parliament\ParlGroup;
use App\Models\Result;
use App\Models\Scenario;
use App\Models\Vote;
use App\Parliament\Roster;
use App\Tally\ScenarioService;
use App\Tally\ScenarioSource;
use App\Tally\ScenarioSourceSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What members and guests can both do with scenarios: list, compare, create,
 * edit and delete. ScenarioPolicy decides who may.
 */
trait ManagesScenarios
{
    protected function createScenario(Request $request, Vote $vote, Actor $actor): Scenario
    {
        Gate::authorize('create', [Scenario::class, $vote]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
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
            $validated['description'] ?? null,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('scenarios.created')]);

        return $scenario;
    }

    /**
     * A scenario of another vote or an official result, of the same council,
     * that the actor may see; guests only see their affair.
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
            $result = Result::query()->whereKey($validated['from_result'])->whereHas('affair')->with('officialVote')->first();

            if ($result === null || $result->officialVote->council !== $vote->council || Gate::denies('view', $result)) {
                throw ValidationException::withMessages(['from_result' => __('scenarios.source_unavailable')]);
            }

            return ScenarioSource::result($result, $swap);
        }

        return null;
    }

    protected function createScenarioPage(Request $request, Affair $affair, Vote $vote, Actor $actor): Response
    {
        Gate::authorize('create', [Scenario::class, $vote]);

        $from = $request->query('from');

        return Inertia::render('votes/CreateScenario', app(CreateScenarioPage::class)->props($affair, $vote, $actor, is_string($from) && Str::isUuid($from) ? $from : null));
    }

    protected function scenarioSourcesFor(Request $request, Vote $vote, Actor $actor): JsonResponse
    {
        Gate::authorize('create', [Scenario::class, $vote]);

        $search = (string) ($request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? '');
        $members = app(Roster::class)->members($vote->council, $vote->roster_date)->pluck('person_id')->all();

        return response()->json(app(ScenarioSourceSearch::class)->search($vote, $actor, array_values($members), $search));
    }

    protected function scenarioListPage(Request $request, Affair $affair, Vote $vote, Actor $actor): Response
    {
        Gate::authorize('view', $vote);

        $compare = array_values(array_filter((array) $request->query('compare', []), is_string(...)));

        return Inertia::render('votes/Scenarios', app(ScenarioListPage::class)->props($affair, $vote, $actor, $compare));
    }

    protected function updateScenarioDetails(Request $request, Scenario $scenario, Actor $actor): void
    {
        Gate::authorize('update', $scenario);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);
        app(ScenarioService::class)->update($scenario, $validated['name'], $validated['description'] ?? null, $actor);
    }

    protected function deleteScenario(Scenario $scenario, Actor $actor): void
    {
        Gate::authorize('delete', $scenario);

        app(ScenarioService::class)->delete($scenario, $actor);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('scenarios.deleted')]);
    }
}
